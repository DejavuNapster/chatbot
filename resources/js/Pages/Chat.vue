<script setup>
import { Head, Link, router, usePoll } from '@inertiajs/vue3';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import ConversationSidebar from '../Components/ConversationSidebar.vue';
import MessageComposer from '../Components/MessageComposer.vue';
import MessageItem from '../Components/MessageItem.vue';
import ModelPicker from '../Components/ModelPicker.vue';
import { TURN_PROPS, useTurn } from '../composables/useTurn';
import { isRunning } from '../lib/command';
import { post } from '../lib/http';

const props = defineProps({
    conversations: { type: Array, required: true },
    conversation: { type: Object, default: null },
    messages: { type: Array, required: true },
    activeTurn: { type: Object, default: null },
    models: { type: Array, required: true },
    selectedModelId: { type: Number, default: null },
    skills: { type: Array, required: true },
    uploadLimits: { type: Object, required: true },
});

const { turn, run, stop, refresh } = useTurn();

const modelId = ref(props.selectedModelId);
const model = computed(() => props.models.find(({ id }) => id === modelId.value) ?? null);
const problem = ref('');
const sidebarOpen = ref(false);

const isLive = computed(() => turn.phase !== 'idle');

// Giliran yang masih berjalan di server, tetapi tidak sedang ditampilkan oleh halaman ini.
const detachedTurn = computed(() => (isLive.value ? null : props.activeTurn));

// Dimulai dari halaman ini, tetapi halamannya belum menerima keadaan terbarunya.
const isStartingCommand = ref(false);
const runningCommand = computed(() => props.messages.flatMap(({ commands }) => commands ?? []).find(isRunning) ?? null);
const isCommandActive = computed(() => isStartingCommand.value || runningCommand.value !== null);
const isBusy = computed(() => isLive.value || detachedTurn.value !== null || isCommandActive.value);

// Rencana tetap berjalan di server walaupun halaman yang menjalankannya sudah ditutup.
const hasRunningPlan = computed(() => props.messages.some(({ plans }) => plans?.some(({ status }) => status === 'running')));
const poll = usePoll(2000, { only: TURN_PROPS }, { autoStart: false });

watch(
    () => detachedTurn.value !== null || (!isLive.value && hasRunningPlan.value),
    (isWaiting) => (isWaiting ? poll.start() : poll.stop()),
    { immediate: true },
);

const commandPoll = usePoll(1000, { only: ['messages'] }, { autoStart: false });

watch(isCommandActive, (isActive) => (isActive ? commandPoll.start() : commandPoll.stop()), { immediate: true });

const shown = computed(() => {
    const saved = turn.replaces ? props.messages.slice(0, -turn.replaces) : props.messages;

    if (turn.resumes) {
        // Lanjutannya tersimpan di jawaban yang sama, jadi langsung ditulis di sana.
        const paused = saved.at(-1);

        return [...saved.slice(0, -1), { ...paused, text: [paused.text, turn.answer].filter(Boolean).join('\n\n') }];
    }

    if (isLive.value) {
        return [...saved, { id: 'pertanyaan', role: 'user', text: turn.question, attachments: turn.attachments }];
    }

    return detachedTurn.value && detachedTurn.value.text !== null
        ? [...saved, { id: 'pertanyaan', role: 'user', text: detachedTurn.value.text, attachments: detachedTurn.value.attachments }]
        : saved;
});

const status = computed(() => {
    if (detachedTurn.value) {
        return 'Masih menjawab…';
    }

    return { waiting: 'Menunggu model…', thinking: turn.activity || 'Sedang berpikir…', stopping: 'Menghentikan…' }[turn.phase] ?? '';
});

function send({ text, uploads }) {
    problem.value = '';

    return run(
        '/turns',
        { text, model_id: modelId.value, conversation_id: props.conversation?.id ?? null, upload_ids: uploads.map(({ id }) => id) },
        { question: text, attachments: uploads, model: model.value.name },
    );
}

async function retry() {
    const question = props.messages.at(-2);

    problem.value =
        (await run(
            `/c/${props.conversation.id}/retry`,
            { model_id: modelId.value },
            { question: question.text, attachments: question.attachments, model: model.value?.name ?? '', replaces: 2 },
        )) ?? '';
}

async function resume() {
    problem.value = (await run(`/c/${props.conversation.id}/resume`, {}, { resumes: true })) ?? '';
}

async function onDecided() {
    isStartingCommand.value = false;
    await refresh();

    if (!isBusy.value && props.messages.at(-1)?.can_resume) {
        await resume();
    }
}

async function stopActive() {
    if (detachedTurn.value) {
        await stop(detachedTurn.value.turn_id);
        await refresh();
    } else if (runningCommand.value) {
        await post(`/commands/${runningCommand.value.id}/stop`);
    } else {
        await stop();
    }
}

const title = ref('');
const isRenaming = ref(false);

function startRenaming() {
    title.value = props.conversation.title;
    isRenaming.value = true;
}

function rename() {
    router.patch(`/c/${props.conversation.id}`, { title: title.value }, { preserveScroll: true, preserveState: true, onSuccess: () => (isRenaming.value = false) });
}

const isDeleting = ref(false);

function destroy() {
    router.delete(`/c/${props.conversation.id}`);
}

const scroller = useTemplateRef('scroller');
let followsEnd = true;

function onScroll() {
    const { scrollTop, scrollHeight, clientHeight } = scroller.value;
    followsEnd = scrollHeight - scrollTop - clientHeight < 80;
}

watch(
    () => [shown.value, turn.answer],
    async () => {
        await nextTick();

        if (followsEnd && scroller.value) {
            scroller.value.scrollTop = scroller.value.scrollHeight;
        }
    },
    { immediate: true },
);
</script>

<template>
    <div class="flex h-dvh">
        <Head :title="conversation?.title" />

        <div v-if="sidebarOpen" class="fixed inset-0 z-10 bg-black/40 md:hidden" @click="sidebarOpen = false" />
        <aside
            class="fixed inset-y-0 left-0 z-20 w-72 shrink-0 border-r border-stone-200 bg-stone-100 md:static md:block dark:border-stone-800 dark:bg-stone-900"
            :class="{ hidden: !sidebarOpen }"
        >
            <ConversationSidebar :conversations="conversations" :current-id="conversation?.id" />
        </aside>

        <main class="flex min-w-0 flex-1 flex-col">
            <header class="flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-stone-200 px-4 py-2.5 dark:border-stone-800">
                <button type="button" class="button md:hidden" aria-label="Buka daftar percakapan" @click="sidebarOpen = true">☰</button>

                <form v-if="isRenaming" class="flex min-w-0 flex-1 gap-2" @submit.prevent="rename">
                    <input v-model="title" class="field" maxlength="255" required aria-label="Judul percakapan" @keydown.esc="isRenaming = false" />
                    <button class="button">Simpan</button>
                </form>
                <template v-else>
                    <h1 class="min-w-0 flex-1 truncate font-medium">{{ conversation?.title ?? 'Obrolan baru' }}</h1>
                    <template v-if="conversation && !isLive">
                        <template v-if="isDeleting">
                            <span class="text-sm">Hapus percakapan ini?</span>
                            <button type="button" class="button text-red-700 dark:text-red-400" @click="destroy">Ya, hapus</button>
                            <button type="button" class="button" @click="isDeleting = false">Batal</button>
                        </template>
                        <template v-else>
                            <button type="button" class="button" @click="startRenaming">Ubah judul</button>
                            <button type="button" class="button" @click="isDeleting = true">Hapus</button>
                        </template>
                    </template>
                </template>

                <ModelPicker v-if="models.length" v-model="modelId" class="max-md:w-full max-md:max-w-none" :models="models" />
            </header>

            <div ref="scroller" class="min-h-0 flex-1 overflow-y-auto" @scroll="onScroll">
                <div class="mx-auto max-w-3xl space-y-6 px-4 py-6">
                    <div v-if="models.length === 0" class="space-y-3 py-20 text-center">
                        <p class="text-lg font-medium">Belum ada model yang bisa dipakai</p>
                        <p class="text-stone-500">Tambahkan provider, misalnya LM Studio, lalu ambil daftar modelnya.</p>
                        <Link href="/settings" class="button button-primary inline-block">Buka Pengaturan</Link>
                    </div>
                    <p v-else-if="shown.length === 0" class="py-20 text-center text-lg text-stone-500">Apa yang ingin Anda kerjakan?</p>

                    <MessageItem
                        v-for="message in shown"
                        :key="message.id"
                        :message="message"
                        :can-retry="!isBusy && message.can_retry && model !== null"
                        :can-resume="!isBusy && message.can_resume"
                        :busy="isBusy"
                        @retry="retry"
                        @resume="resume"
                        @command-started="isStartingCommand = true"
                        @decided="onDecided"
                        @plan-undone="refresh"
                    />

                    <MessageItem v-if="turn.answer && !turn.resumes" :message="{ role: 'assistant', text: turn.answer, model: turn.model, status: 'answering' }" />
                    <p v-if="status" class="animate-pulse text-sm text-stone-500" role="status">{{ status }}</p>
                    <p v-if="problem" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ problem }}</p>
                </div>
            </div>

            <div class="border-t border-stone-200 px-4 py-3 dark:border-stone-800">
                <MessageComposer
                    class="mx-auto max-w-3xl"
                    :model="model"
                    :skills="skills"
                    :limits="uploadLimits"
                    :busy="isBusy"
                    :stopping="turn.phase === 'stopping' || runningCommand?.status === 'stopping'"
                    :submit="send"
                    @stop="stopActive"
                />
            </div>
        </main>
    </div>
</template>
