import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, reactive } from 'vue';
import { readEvents } from '../lib/events';
import { post, RequestFailed } from '../lib/http';

/** Bagian halaman yang berubah setelah satu giliran selesai. */
export const TURN_PROPS = ['conversations', 'conversation', 'messages', 'activeTurn', 'canChangeFiles'];

const idle = () => ({ phase: 'idle', id: null, conversationId: null, question: '', attachments: [], model: '', activity: '', thought: '', thoughtSeconds: null, answer: '', replaces: 0, resumes: false });

/**
 * Menjalankan satu giliran obrolan dari sisi browser.
 *
 * phase: idle, waiting, thinking, answering, atau stopping
 */
export function useTurn() {
    const turn = reactive(idle());
    let connection = null;

    function handle(event) {
        if (event.type === 'started') {
            turn.id = event.turn_id;
            turn.conversationId = event.conversation_id;

            // Alamat langsung diganti supaya percakapan baru tetap terbuka kalau halaman dimuat ulang.
            const url = `/c/${event.conversation_id}`;

            if (window.location.pathname !== url) {
                router.replace({ url, preserveState: true, preserveScroll: true });
            }
        } else if (event.type === 'thinking' && turn.phase !== 'stopping') {
            turn.phase = 'thinking';
            turn.activity = event.activity ?? '';
            turn.thought += event.delta ?? '';
        } else if (event.type === 'thought') {
            turn.thoughtSeconds = event.seconds;
        } else if (event.type === 'compacting' && turn.phase !== 'stopping') {
            turn.phase = 'thinking';
            turn.activity = event.steps > 1 ? `Meringkas percakapan, bagian ${event.step} dari ${event.steps}…` : 'Meringkas percakapan…';
        } else if (event.type === 'text') {
            turn.answer += event.delta;

            if (turn.phase !== 'stopping') {
                turn.phase = 'answering';
            }
        }
    }

    function refresh() {
        return new Promise((resolve) => router.reload({ only: TURN_PROPS, onFinish: resolve }));
    }

    /**
     * @returns {Promise<string|null>} pesan kesalahan kalau giliran tidak sempat dimulai, atau kalau peringkasannya gagal
     */
    async function run(url, payload, preview) {
        Object.assign(turn, idle(), preview, { phase: 'waiting' });
        connection = new AbortController();
        const { signal } = connection;
        let failure = null;

        try {
            const response = await post(url, payload, signal);

            for await (const event of readEvents(response.body)) {
                handle(event);

                // Kegagalan menjawab tersimpan di percakapannya, tetapi kegagalan meringkas tidak.
                failure = turn.question === '' && !turn.resumes && event.type === 'failed' ? event.message : failure;
            }
        } catch (error) {
            if (signal.aborted) {
                return null;
            }

            if (error instanceof RequestFailed) {
                Object.assign(turn, idle());

                return error.message;
            }

            // Koneksi putus di tengah jawaban. Server tetap menyelesaikannya, dan halaman akan memantaunya.
        }

        await refresh();
        Object.assign(turn, idle());

        return failure;
    }

    async function stop(turnId = turn.id) {
        if (!turnId) {
            return;
        }

        if (turn.id === turnId) {
            turn.phase = 'stopping';
        }

        await post(`/turns/${turnId}/stop`);
    }

    // Pindah halaman hanya memutus tampilan. Jawaban tetap diselesaikan dan disimpan di server.
    onBeforeUnmount(() => connection?.abort());

    return { turn, run, stop, refresh };
}
