<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { toSafeHtml } from '../lib/markdown';
import AttachmentList from './AttachmentList.vue';
import MemoryChanges from './MemoryChanges.vue';

const props = defineProps({
    message: { type: Object, required: true },
    canRetry: { type: Boolean, default: false },
});

defineEmits(['retry']);

const html = computed(() => (props.message.role === 'assistant' ? toSafeHtml(props.message.text) : ''));
</script>

<template>
    <article v-if="message.role === 'user'" class="ml-auto flex max-w-[85%] flex-col items-end gap-2">
        <AttachmentList :attachments="message.attachments" />
        <p class="rounded-2xl rounded-br-md bg-teal-700 px-4 py-2.5 break-words whitespace-pre-wrap text-white">{{ message.text }}</p>
    </article>

    <article v-else class="space-y-2">
        <p class="text-xs font-medium text-stone-500 dark:text-stone-400">{{ message.model }}</p>
        <!-- eslint-disable-next-line vue/no-v-html -- sudah disaring oleh toSafeHtml -->
        <div v-if="message.text" class="markdown" v-html="html" />
        <p v-if="message.status === 'stopped'" class="text-sm text-stone-500">Dihentikan</p>
        <p v-if="message.files?.length" class="text-sm break-words text-stone-500 dark:text-stone-400">Membaca: {{ message.files.join(', ') }}</p>
        <p v-if="message.sources?.length" class="text-sm text-stone-500 dark:text-stone-400">
            Dari percakapan:
            <template v-for="(source, index) in message.sources" :key="source.id">
                <template v-if="index">, </template><Link :href="`/c/${source.id}`" class="underline">{{ source.title }}</Link>
            </template>
        </p>
        <MemoryChanges v-if="message.memory_changes?.length" :changes="message.memory_changes" />

        <div v-if="message.status === 'failed'" class="space-y-2 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">
            <p>{{ message.error }}</p>
            <div class="flex gap-2">
                <button v-if="canRetry" type="button" class="button" @click="$emit('retry')">Coba lagi</button>
                <Link v-if="message.needs_settings" href="/settings" class="button">Buka Pengaturan</Link>
            </div>
        </div>
    </article>
</template>
