<script setup>
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { describeCommand, isRunning } from '../lib/command';
import { post, RequestFailed } from '../lib/http';
import RevealedText from './RevealedText.vue';

const props = defineProps({
    command: { type: Object, required: true },
    /** Benar kalau ada jawaban atau perintah lain yang sedang berjalan. */
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['started', 'decided']);

const state = computed(() => describeCommand(props.command));
const isPending = computed(() => props.command.status === 'pending');

const isSending = ref(false);
const problem = ref('');

async function send(action, body) {
    isSending.value = true;
    problem.value = '';

    try {
        await post(`/commands/${props.command.id}/${action}`, body);
    } catch (error) {
        problem.value = error instanceof RequestFailed ? error.message : 'Terjadi kesalahan. Muat ulang halaman untuk melihat hasilnya.';
    } finally {
        isSending.value = false;
    }
}

async function decide(action, body = {}) {
    await send(action, body);
    emit('decided');
}

function run() {
    emit('started');

    // Baru dijawab setelah perintahnya berakhir.
    return decide('run');
}

const isStopping = ref(false);

async function stop() {
    isStopping.value = true;
    await post(`/commands/${props.command.id}/stop`).catch(() => (isStopping.value = false));
}

const output = useTemplateRef('output');

// Selama berjalan, tampilan mengikuti baris terbaru kecuali pengguna sedang membaca bagian atasnya.
watch(
    () => props.command.output,
    async () => {
        const { scrollTop, scrollHeight, clientHeight } = output.value ?? {};
        const followsEnd = output.value && scrollHeight - scrollTop - clientHeight < 40;
        await nextTick();

        if (output.value && followsEnd) {
            output.value.scrollTop = output.value.scrollHeight;
        }
    },
);
</script>

<template>
    <section class="overflow-hidden rounded-lg border border-stone-200 text-sm dark:border-stone-800" :class="{ 'border-teal-600 dark:border-teal-600': isPending || command.awaits_sharing }" :aria-label="state.title">
        <header class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-2">
            <p class="min-w-0 flex-1 basis-48">
                <span class="font-medium" :class="{ 'animate-pulse': isRunning(command) }">{{ state.title }}</span>
                <span v-if="state.detail" class="text-stone-500 dark:text-stone-400"> · {{ state.detail }}</span>
            </p>
            <button v-if="isRunning(command)" type="button" class="button" :disabled="isStopping || command.status === 'stopping'" @click="stop">Stop</button>
        </header>

        <div class="space-y-2 border-t border-stone-200 px-3 py-3 dark:border-stone-800">
            <p v-if="command.purpose"><span class="text-stone-500 dark:text-stone-400">Tujuan menurut model: </span><RevealedText :text="command.purpose" /></p>
            <!-- Selalu tampil utuh tanpa gulir, supaya tidak ada bagian perintah yang terlewat. -->
            <pre class="rounded bg-stone-100 px-3 py-2 font-mono text-xs dark:bg-stone-800"><RevealedText :text="command.command" /></pre>
            <p class="break-words text-stone-500 dark:text-stone-400">Folder: <RevealedText :text="command.folder" /></p>
            <ul v-if="isPending && command.risks.length" class="space-y-1 text-amber-800 dark:text-amber-400">
                <li v-for="risk in command.risks" :key="risk" class="flex gap-2"><span aria-hidden="true">⚠</span>{{ risk }}</li>
            </ul>
        </div>

        <div v-if="state.hasOutput" class="border-t border-stone-200 dark:border-stone-800">
            <pre v-if="command.output" ref="output" class="max-h-80 overflow-y-auto px-3 py-2 font-mono text-xs" tabindex="0" aria-label="Hasil perintah"><RevealedText :text="command.output" /></pre>
            <p v-else class="px-3 py-2 text-stone-500 dark:text-stone-400">{{ isRunning(command) ? 'Belum ada hasil.' : 'Tidak ada tulisan yang dihasilkan.' }}</p>
        </div>

        <footer v-if="isPending" class="flex flex-wrap items-center gap-2 border-t border-stone-200 px-3 py-2 dark:border-stone-800">
            <button type="button" class="button button-primary" :disabled="busy || isSending" @click="run">Jalankan</button>
            <button type="button" class="button" :disabled="busy || isSending" @click="decide('decline')">Jangan</button>
            <p class="min-w-0 flex-1 basis-64 text-stone-500 dark:text-stone-400">Tidak bisa diurungkan. Perintah tanpa tanda peringatan pun bisa berbahaya.</p>
        </footer>
        <footer v-else-if="state.sharing" class="flex flex-wrap items-center gap-2 border-t border-stone-200 px-3 py-2 dark:border-stone-800">
            <p class="min-w-0 flex-1 basis-48 text-stone-500 dark:text-stone-400">{{ state.sharing }}</p>
            <template v-if="command.awaits_sharing">
                <button type="button" class="button button-primary" :disabled="busy || isSending" @click="decide('share', { share: true })">Kirim hasil</button>
                <button type="button" class="button" :disabled="busy || isSending" @click="decide('share', { share: false })">Jangan kirim</button>
            </template>
        </footer>
        <p v-if="problem" class="border-t border-stone-200 px-3 py-2 text-red-700 dark:border-stone-800 dark:text-red-400" role="alert">{{ problem }}</p>
    </section>
</template>
