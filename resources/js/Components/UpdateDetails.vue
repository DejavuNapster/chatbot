<script setup>
import { computed, onBeforeUnmount, ref } from 'vue';
import { get, post } from '../lib/http';
import { toSafeHtml } from '../lib/markdown';
import { formatTime } from '../lib/panel';
import { formatSize } from '../lib/plan';
import { downloadText } from '../lib/update';
import LoadingModal from './LoadingModal.vue';

const props = defineProps({
    release: { type: Object, required: true },
    canInstall: { type: Boolean, required: true },
});

const POLL_EVERY = 500;

/** '' sebelum tombolnya ditekan, lalu 'downloading', lalu 'installing' sampai jendelanya ditutup Chatbot.exe. */
const phase = ref('');
const received = ref(0);
const problem = ref('');
let timer = null;

const notes = computed(() => toSafeHtml(props.release.notes));

async function install() {
    phase.value = 'downloading';
    problem.value = '';
    received.value = 0;
    timer = setInterval(watchProgress, POLL_EVERY);

    try {
        await post('/panel/updates');
        phase.value = 'installing';
    } catch (error) {
        problem.value = error.message;
        phase.value = '';
    } finally {
        clearInterval(timer);
    }
}

async function watchProgress() {
    // Kemajuan yang gagal dibaca tidak menghentikan unduhannya.
    received.value = (await get('/panel/updates/progress').catch(() => null))?.received ?? received.value;
}

onBeforeUnmount(() => clearInterval(timer));
</script>

<template>
    <div class="space-y-4">
        <p class="text-sm text-stone-600 dark:text-stone-400">Terbit {{ formatTime(release.published_at) }}, {{ formatSize(release.size) }}</p>
        <!-- eslint-disable-next-line vue/no-v-html -- sudah disaring oleh toSafeHtml -->
        <div v-if="release.notes" class="markdown text-sm" v-html="notes" />

        <template v-if="canInstall">
            <p class="text-sm text-stone-600 dark:text-stone-400">Chatbot akan tertutup sebentar, lalu terbuka lagi sendiri. Percakapan dan pengaturan tetap ada, tetapi pesan yang belum dikirim akan hilang.</p>
            <p v-if="problem" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ problem }}</p>
            <button type="button" class="button button-primary" @click="install">Perbarui sekarang</button>
        </template>
        <p v-else class="text-sm text-stone-600 dark:text-stone-400">Chatbot ini dijalankan dari kode sumbernya, jadi perbarui dengan mengambil kode terbaru. Langkahnya ada di README.</p>

        <LoadingModal v-if="phase === 'downloading'" :title="`Mengunduh versi ${release.version}`" :detail="downloadText(received, release.size)" />
        <LoadingModal
            v-else-if="phase === 'installing'"
            :title="`Memasang versi ${release.version}`"
            detail="Jendela ini akan tertutup, lalu Chatbot terbuka lagi sendiri."
            slow-detail="Kalau Chatbot terbuka di tab browser, tutup tab ini. Tab baru akan terbuka sendiri."
        />
    </div>
</template>
