<script setup>
import { computed, ref } from 'vue';
import { isRunning } from '../lib/command';
import { post, RequestFailed } from '../lib/http';
import { describeToolUse } from '../lib/tools';
import AppIcon from './AppIcon.vue';
import ToolUseDetails from './ToolUseDetails.vue';

const props = defineProps({
    use: { type: Object, required: true },
    /** Benar kalau ada jawaban, perintah, atau alat lain yang sedang berjalan. */
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['started', 'decided']);

const state = computed(() => describeToolUse(props.use));
const isPending = computed(() => props.use.status === 'pending');

// Alat yang langsung jalan tidak menunggu siapa pun, jadi rinciannya baru dibuka kalau diminta.
const isOpen = ref(!props.use.is_direct);
const isSending = ref(false);
const problem = ref('');

async function decide(action) {
    isSending.value = true;
    problem.value = '';

    try {
        await post(`/tool-uses/${props.use.id}/${action}`);
    } catch (error) {
        problem.value = error instanceof RequestFailed ? error.message : 'Terjadi kesalahan. Muat ulang halaman untuk melihat hasilnya.';
    } finally {
        isSending.value = false;
    }

    emit('decided');
}

function run() {
    emit('started');

    // Baru dijawab setelah alatnya berakhir.
    return decide('run');
}

const isStopping = ref(false);

async function stop() {
    isStopping.value = true;
    await post(`/tool-uses/${props.use.id}/stop`).catch(() => (isStopping.value = false));
}
</script>

<template>
    <section class="overflow-hidden rounded-lg border border-stone-200 text-sm dark:border-stone-800" :class="{ 'border-teal-600 dark:border-teal-600': isPending }" :aria-label="state.title">
        <header class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-2">
            <p class="min-w-0 flex-1 basis-48 break-words">
                <span class="font-medium" :class="{ 'animate-pulse': isRunning(use) }">{{ state.title }}</span>
                <span class="text-stone-500 dark:text-stone-400"> · {{ use.server_name }}{{ state.detail ? ` · ${state.detail}` : '' }}</span>
            </p>
            <button v-if="isRunning(use)" type="button" class="button" :disabled="isStopping" @click="stop">Stop</button>
            <button v-else-if="!isPending" type="button" class="icon-button" :aria-expanded="isOpen" aria-label="Rincian alat" @click="isOpen = !isOpen">
                <AppIcon name="chevron" class="transition-transform" :class="{ 'rotate-180': isOpen }" />
            </button>
        </header>

        <div v-if="isOpen || isPending" class="border-t border-stone-200 px-3 py-3 dark:border-stone-800">
            <ToolUseDetails :use="use" />
        </div>

        <footer v-if="isPending" class="flex flex-wrap items-center gap-2 border-t border-stone-200 px-3 py-2 dark:border-stone-800">
            <button type="button" class="button button-primary" :disabled="busy || isSending" @click="run">Jalankan</button>
            <button type="button" class="button" :disabled="busy || isSending" @click="decide('decline')">Jangan</button>
            <p class="min-w-0 flex-1 basis-64 text-stone-500 dark:text-stone-400">
                <template v-if="use.hints.length">Menurut server: {{ use.hints.join(', ') }}. </template>{{ state.sharing || 'Tidak bisa diurungkan dari aplikasi ini.' }}
            </p>
        </footer>
        <p v-else-if="isOpen && state.sharing" class="border-t border-stone-200 px-3 py-2 text-stone-500 dark:border-stone-800 dark:text-stone-400">{{ state.sharing }}</p>
        <p v-if="problem" class="border-t border-stone-200 px-3 py-2 text-red-700 dark:border-stone-800 dark:text-red-400" role="alert">{{ problem }}</p>
    </section>
</template>
