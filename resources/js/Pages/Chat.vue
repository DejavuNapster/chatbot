<script>
/** Penyedia yang sudah diminta melengkapi keterangan modelnya sejak aplikasi dibuka. */
const describedProviders = new Set();
</script>

<script setup>
import { Head, Link, router, usePage, usePoll } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, useTemplateRef, watch } from 'vue';
import AppFrame from '../Components/AppFrame.vue';
import AppIcon from '../Components/AppIcon.vue';
import AppMark from '../Components/AppMark.vue';
import ContextMeter from '../Components/ContextMeter.vue';
import ConversationSidebar from '../Components/ConversationSidebar.vue';
import DropMenu from '../Components/DropMenu.vue';
import ManageDialog from '../Components/ManageDialog.vue';
import MessageComposer from '../Components/MessageComposer.vue';
import MessageItem from '../Components/MessageItem.vue';
import ModelPicker from '../Components/ModelPicker.vue';
import PermissionMode from '../Components/PermissionMode.vue';
import SummaryMarker from '../Components/SummaryMarker.vue';
import { useModelChoice } from '../composables/useModelChoice';
import { TURN_PROPS, useTurn } from '../composables/useTurn';
import { post, put } from '../lib/http';
import { deleteWarning, editWarning, replacedBy } from '../lib/message';
import { greeting } from '../lib/panel';
import { runningAction } from '../lib/tools';

const props = defineProps({
    conversations: { type: Array, required: true },
    conversation: { type: Object, default: null },
    messages: { type: Array, required: true },
    activeTurn: { type: Object, default: null },
    models: { type: Array, required: true },
    selectedModelId: { type: Number, default: null },
    selectedEffort: { type: String, default: null },
    /** Penyedia yang keterangan modelnya belum pernah diambil. */
    undescribedProviders: { type: Array, required: true },
    canChangeFiles: { type: Boolean, required: true },
    skills: { type: Array, required: true },
    uploadLimits: { type: Object, required: true },
    /** Skill dan alat yang terpasang, dan izin PC. Hanya ada selama jendelanya terbuka. */
    installed: { type: Object, default: null },
    computer: { type: Object, default: null },
});

const page = usePage();
const { turn, run, stop, refresh } = useTurn();

const hello = `${greeting(new Date().getHours())}, ${page.props.user.name}`;

const { families, family, effort, model, payload: choice, chooseFamily, chooseEffort } = useModelChoice(props);
const problem = ref('');

onMounted(async () => {
    const waiting = props.undescribedProviders.filter((id) => !describedProviders.has(id));

    // Ditandai dulu, supaya penyedia yang mati tidak ditanya lagi di setiap halaman.
    waiting.forEach((id) => describedProviders.add(id));
    await Promise.allSettled(waiting.map((id) => post(`/settings/providers/${id}/describe`)));

    if (waiting.length) {
        router.reload({ only: ['models'] });
    }
});

const isAutomatic = ref(props.conversation?.is_automatic ?? false);

async function changeMode(value) {
    const conversationId = props.conversation?.id ?? turn.conversationId;

    problem.value = '';

    try {
        // Percakapan baru membawa modenya bersama pesan pertama.
        if (conversationId) {
            await put(`/c/${conversationId}/mode`, { is_automatic: value });
        }

        isAutomatic.value = value;
    } catch (error) {
        problem.value = error.message;
    }
}

const isLive = computed(() => turn.phase !== 'idle');

// Giliran yang masih berjalan di server, tetapi tidak sedang ditampilkan oleh halaman ini.
const detachedTurn = computed(() => (isLive.value ? null : props.activeTurn));

// Dimulai dari halaman ini, tetapi halamannya belum menerima keadaan terbarunya.
const isStartingAction = ref(false);
const running = computed(() => runningAction(props.messages));
const isActionActive = computed(() => isStartingAction.value || running.value !== null);
const isBusy = computed(() => isLive.value || detachedTurn.value !== null || isActionActive.value);

// Rencana tetap berjalan di server walaupun halaman yang menjalankannya sudah ditutup.
const hasRunningPlan = computed(() => props.messages.some(({ plans }) => plans?.some(({ status }) => status === 'running')));
const poll = usePoll(2000, { only: TURN_PROPS }, { autoStart: false });

watch(
    () => detachedTurn.value !== null || (!isLive.value && hasRunningPlan.value),
    (isWaiting) => (isWaiting ? poll.start() : poll.stop()),
    { immediate: true },
);

const actionPoll = usePoll(1000, { only: ['messages'] }, { autoStart: false });

watch(isActionActive, (isActive) => (isActive ? actionPoll.start() : actionPoll.stop()), { immediate: true });

/** Pikiran dari giliran yang sedang tampil, atau null kalau modelnya belum berpikir. */
const liveThinking = computed(() =>
    turn.thought || turn.thoughtSeconds !== null ? { text: turn.thought, seconds: turn.thoughtSeconds, isActive: turn.phase === 'thinking' && !turn.activity } : null,
);

const shown = computed(() => {
    const saved = turn.replaces ? props.messages.slice(0, -turn.replaces) : props.messages;

    if (turn.resumes) {
        // Lanjutannya tersimpan di jawaban yang sama, jadi langsung ditulis di sana.
        const paused = saved.at(-1);

        const thinking = liveThinking.value ? { ...liveThinking.value, text: (paused.thinking?.text ?? '') + turn.thought } : paused.thinking;

        return [...saved.slice(0, -1), { ...paused, thinking, text: [paused.text, turn.answer].filter(Boolean).join('\n\n') }];
    }

    // Tanpa pertanyaan berarti percakapannya hanya diringkas.
    if (isLive.value && turn.question) {
        return [...saved, { id: 'pertanyaan', role: 'user', text: turn.question, attachments: turn.attachments }];
    }

    return detachedTurn.value && detachedTurn.value.text !== null
        ? [...saved, { id: 'pertanyaan', role: 'user', text: detachedTurn.value.text, attachments: detachedTurn.value.attachments }]
        : saved;
});

const LIVE = 'jawaban';

/** Jawaban yang isi pikirannya sedang dibuka. */
const openThoughts = ref(new Set());

function toggleThought(id, isOpen) {
    openThoughts.value[isOpen ? 'add' : 'delete'](id);
}

// Yang dibuka saat model bekerja tetap terbuka setelah jawabannya tersimpan dengan nomornya sendiri.
watch(isLive, () => {
    if (openThoughts.value.delete(LIVE) && !isLive.value) {
        toggleThought(props.messages.at(-1)?.id, true);
    }
});

// Kotak tulisnya tetap elemen yang sama saat pindah dari tengah ke bawah, supaya tulisan yang gagal terkirim bisa dikembalikan.
const isEmpty = computed(() => shown.value.length === 0);

const status = computed(() => {
    if (detachedTurn.value) {
        return 'Masih bekerja…';
    }

    // Selama isi pikirannya mengalir, keterangannya ada di atas isi itu.
    if (liveThinking.value?.isActive) {
        return '';
    }

    return { waiting: 'Menunggu model…', thinking: turn.activity || 'Sedang berpikir…', stopping: 'Menghentikan…' }[turn.phase] ?? '';
});

function send({ text, uploads }) {
    problem.value = '';

    return run(
        '/turns',
        { ...choice.value, text, conversation_id: props.conversation?.id ?? null, is_automatic: isAutomatic.value, upload_ids: uploads.map(({ id }) => id) },
        { question: text, attachments: uploads, model: model.value.name },
    );
}

async function retry() {
    const question = props.messages.at(-2);

    problem.value =
        (await run(
            `/c/${props.conversation.id}/retry`,
            choice.value,
            { question: question.text, attachments: question.attachments, model: model.value?.name ?? '', replaces: 2 },
        )) ?? '';
}

/** Pesan yang sedang diedit. Disimpan di sini, karena pesannya hilang dari layar selama penggantinya dikirim. */
const editing = ref(null);
const canChange = computed(() => !isBusy.value && !hasRunningPlan.value);

async function sendEdit(message) {
    const sent = editing.value;

    editing.value = null;
    followsEnd = true;

    const failure = await run(
        `/c/${props.conversation.id}/messages/${message.id}/edit`,
        { ...choice.value, text: sent.text },
        { question: sent.text, attachments: message.attachments, model: model.value?.name ?? '', replaces: replacedBy(props.messages, message.id) },
    );

    if (failure) {
        editing.value = { ...sent, problem: failure };
    }
}

function destroyMessage(message) {
    router.delete(`/c/${props.conversation.id}/messages/${message.id}`, { preserveScroll: true, preserveState: true });
}

async function compact() {
    problem.value = (await run(`/c/${props.conversation.id}/compact`, choice.value, {})) ?? '';
}

async function resume() {
    problem.value = (await run(`/c/${props.conversation.id}/resume`, {}, { resumes: true })) ?? '';
}

async function onDecided() {
    isStartingAction.value = false;
    await refresh();

    if (!isBusy.value && props.messages.at(-1)?.can_resume) {
        await resume();
    }
}

async function stopActive() {
    if (detachedTurn.value) {
        await stop(detachedTurn.value.turn_id);
        await refresh();
    } else if (running.value) {
        await post(`${running.value.url}/stop`);
    } else {
        await stop();
    }
}

/** Jendela pengelola yang terbuka di atas obrolan: '', 'installed', atau 'computer'. */
const managing = ref('');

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
    router.delete(`/c/${props.conversation.id}`, { onFinish: () => (isDeleting.value = false) });
}

const scroller = useTemplateRef('scroller');
let followsEnd = true;

function onScroll() {
    const { scrollTop, scrollHeight, clientHeight } = scroller.value;
    followsEnd = scrollHeight - scrollTop - clientHeight < 80;
}

watch(
    () => [shown.value, turn.answer, turn.thought],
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
    <AppFrame>
        <template #sidebar="{ isCollapsed }">
            <ConversationSidebar :conversations="conversations" :current-id="conversation?.id" :is-collapsed="isCollapsed" />
        </template>

        <template #default="{ openMenu }">
            <main class="flex min-h-0 flex-1 flex-col">
                <Head :title="conversation?.title" />

                <header class="flex min-h-13 flex-wrap items-center gap-2 px-3 py-2">
                    <button type="button" class="icon-button md:hidden" aria-label="Buka daftar percakapan" @click="openMenu"><AppIcon name="menu" /></button>

                    <form v-if="isRenaming" class="flex max-w-xl min-w-0 flex-1 gap-2" @submit.prevent="rename">
                        <input v-model="title" class="field" maxlength="255" required autofocus aria-label="Judul percakapan" @keydown.esc="isRenaming = false" />
                        <button class="button">Simpan</button>
                    </form>
                    <template v-else-if="isDeleting">
                        <span class="text-sm" role="alert">Hapus percakapan ini?</span>
                        <button type="button" class="button text-red-700 dark:text-red-400" @click="destroy">Ya, hapus</button>
                        <button type="button" class="button" @click="isDeleting = false">Batal</button>
                    </template>
                    <h1 v-else-if="conversation" class="min-w-0 text-sm font-medium">
                        <span v-if="isLive" class="block truncate px-2 py-1.5">{{ conversation.title }}</span>
                        <DropMenu v-else :label="`Menu percakapan: ${conversation.title}`" button-class="flex w-full max-w-xl items-center gap-1 rounded-lg px-2 py-1.5 hover:bg-stone-200/70 dark:hover:bg-stone-800">
                            <template #button>
                                <span class="truncate">{{ conversation.title }}</span><AppIcon name="chevron" class="size-4! text-stone-500" />
                            </template>
                            <button type="button" class="menu-item" role="menuitem" @click="startRenaming"><AppIcon name="edit" />Ubah judul</button>
                            <button type="button" class="menu-item text-red-700 dark:text-red-400" role="menuitem" @click="isDeleting = true"><AppIcon name="trash" />Hapus</button>
                        </DropMenu>
                    </h1>
                    <h1 v-else class="sr-only">Obrolan baru</h1>
                </header>

                <div v-if="isEmpty" class="mt-auto px-4 pb-7 text-center">
                    <template v-if="models.length === 0">
                        <p class="font-serif text-4xl">Belum ada model yang bisa dipakai</p>
                        <p class="mt-2 text-stone-600 dark:text-stone-400">Hubungkan langganan Anda, atau tambahkan LM Studio.</p>
                        <Link href="/settings" class="button button-primary mt-5 inline-block">Buka halaman Model</Link>
                    </template>
                    <p v-else class="flex flex-wrap items-center justify-center gap-x-3 gap-y-2 font-serif text-4xl text-balance md:text-5xl"><AppMark class="size-9" />{{ hello }}</p>
                </div>

                <div v-show="!isEmpty" ref="scroller" class="relative min-h-0 flex-1 overflow-y-auto" @scroll="onScroll">
                    <div class="mx-auto max-w-3xl space-y-4 px-4 pt-4 pb-10">
                        <template v-for="message in shown" :key="message.id">
                            <MessageItem
                                :message="message"
                                :can-retry="!isBusy && message.can_retry && model !== null"
                                :can-resume="!isBusy && message.can_resume"
                                :busy="isBusy"
                                :can-change="canChange"
                                :draft="editing?.id === message.id ? editing.text : null"
                                :edit-warning="editing?.id === message.id ? editWarning(messages, message.id) : ''"
                                :edit-problem="editing?.id === message.id ? editing.problem : ''"
                                :delete-warning="message.role === 'user' ? deleteWarning(messages, message.id) : ''"
                                :shows-thought="openThoughts.has(message.id)"
                                @update:shows-thought="toggleThought(message.id, $event)"
                                @update:draft="editing.text = $event"
                                @edit="editing = { id: message.id, text: message.text, problem: '' }"
                                @edit-cancelled="editing = null"
                                @edit-sent="sendEdit(message)"
                                @delete="destroyMessage(message)"
                                @retry="retry"
                                @resume="resume"
                                @action-started="isStartingAction = true"
                                @decided="onDecided"
                                @plan-undone="refresh"
                            />
                            <SummaryMarker v-for="summary in message.summaries" :key="summary.id" :summary="summary" />
                        </template>

                        <MessageItem
                            v-if="(turn.answer || liveThinking) && !turn.resumes"
                            :message="{ role: 'assistant', text: turn.answer, model: turn.model, status: 'answering', thinking: liveThinking }"
                            :shows-thought="openThoughts.has(LIVE)"
                            @update:shows-thought="toggleThought(LIVE, $event)"
                        />
                        <p v-if="status" class="flex animate-pulse items-center gap-2 text-sm text-stone-600 dark:text-stone-400" role="status"><AppMark class="size-5" />{{ status }}</p>
                    </div>
                </div>

                <div class="px-4 pb-4" :class="{ 'mb-auto pb-24!': isEmpty }">
                    <p v-if="problem || page.props.problem" class="mx-auto mb-2 max-w-3xl text-sm text-red-700 dark:text-red-400" role="alert">{{ problem || page.props.problem }}</p>
                    <MessageComposer
                        class="mx-auto max-w-3xl"
                        :model="model"
                        :skills="skills"
                        :limits="uploadLimits"
                        :busy="isBusy"
                        :stopping="turn.phase === 'stopping' || running?.status === 'stopping'"
                        :submit="send"
                        :opens="isEmpty ? 'down' : 'up'"
                        @stop="stopActive"
                        @manage="managing = $event"
                    >
                        <template #start>
                            <PermissionMode v-if="canChangeFiles" :model-value="isAutomatic" :opens="isEmpty ? 'down' : 'up'" @update:model-value="changeMode" />
                        </template>
                        <ContextMeter v-if="model" :conversation-id="isEmpty ? null : conversation?.id" :model="model" :busy="isBusy" :opens="isEmpty ? 'down' : 'up'" @compact="compact" />
                        <ModelPicker v-if="models.length" :families="families" :selected="family" :effort="effort" :opens="isEmpty ? 'down' : 'up'" @choose="chooseFamily" @choose-effort="chooseEffort" />
                    </MessageComposer>
                </div>

                <ManageDialog v-if="managing" :section="managing" :data="managing === 'computer' ? computer : installed" @close="managing = ''" />
            </main>
        </template>
    </AppFrame>
</template>
