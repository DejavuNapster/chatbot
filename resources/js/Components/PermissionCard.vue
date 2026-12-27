<script setup>
import { computed, ref } from 'vue';
import { post, RequestFailed } from '../lib/http';
import { describePermission } from '../lib/permission';
import FolderForm from './FolderForm.vue';
import RevealedText from './RevealedText.vue';

const props = defineProps({
    request: { type: Object, required: true },
    /** Benar kalau ada jawaban, perintah, atau alat yang sedang berjalan. */
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['decided']);

const text = computed(() => describePermission(props.request));
const isPending = computed(() => props.request.status === 'pending');

const url = `/permissions/${props.request.id}`;
const isChoosing = ref(false);
const isSending = ref(false);
const problem = ref('');

async function decide(action) {
    isSending.value = true;
    problem.value = '';

    try {
        await post(`${url}/${action}`);
        emit('decided');
    } catch (error) {
        problem.value = error instanceof RequestFailed ? error.message : 'Terjadi kesalahan. Muat ulang halaman, lalu coba lagi.';
    } finally {
        isSending.value = false;
    }
}

function onFolderSaved() {
    isChoosing.value = false;
    emit('decided');
}

function grant() {
    if (props.request.kind === 'folder') {
        isChoosing.value = true;
    } else {
        decide('grant');
    }
}
</script>

<template>
    <section class="overflow-hidden rounded-lg border border-stone-200 text-sm dark:border-stone-800" :class="{ 'border-teal-600 dark:border-teal-600': isPending }" :aria-label="text.title">
        <header class="px-3 py-2 break-words">
            <span class="font-medium">{{ text.title }}</span>
            <span class="text-stone-500 dark:text-stone-400"> · {{ text.state }}</span>
        </header>

        <div class="space-y-2 border-t border-stone-200 px-3 py-3 dark:border-stone-800">
            <p><span class="text-stone-500 dark:text-stone-400">Alasan menurut model: </span><RevealedText :text="request.reason" /></p>
            <p v-if="request.folder" class="break-all text-stone-500 dark:text-stone-400">Folder: <RevealedText :text="request.folder.path ?? request.folder.name" /></p>
            <template v-if="isPending">
                <p>{{ text.effect }}</p>
                <p v-if="request.read.length" class="break-words text-amber-800 dark:text-amber-400">Sebelum meminta izin ini, model membaca: {{ request.read.join(', ') }}. Pastikan izin ini memang untuk permintaan Anda.</p>
            </template>
        </div>

        <!-- Tetap ada sampai formulirnya selesai, walaupun statusnya sudah berubah lebih dulu. -->
        <div v-if="isChoosing" class="border-t border-stone-200 p-3 dark:border-stone-800">
            <FolderForm :url="`${url}/folder`" @saved="onFolderSaved" @cancel="isChoosing = false" />
        </div>
        <footer v-else-if="isPending" class="flex flex-wrap items-center gap-2 border-t border-stone-200 px-3 py-2 dark:border-stone-800">
            <button type="button" class="button button-primary" :disabled="busy || isSending" @click="grant">{{ text.button }}</button>
            <button type="button" class="button" :disabled="busy || isSending" @click="decide('decline')">Jangan</button>
            <p class="min-w-0 flex-1 basis-56 text-stone-500 dark:text-stone-400">Bisa dicabut lewat tombol + di kolom pesan, lalu Izin PC.</p>
        </footer>
        <p v-if="problem" class="border-t border-stone-200 px-3 py-2 text-red-700 dark:border-stone-800 dark:text-red-400" role="alert">{{ problem }}</p>
    </section>
</template>
