<script setup>
import { computed } from 'vue';
import { toSafeHtml } from '../lib/markdown';
import { formatTokens } from '../lib/usage';
import AppIcon from './AppIcon.vue';

const props = defineProps({ summary: { type: Object, required: true } });

const html = computed(() => toSafeHtml(props.summary.text));
</script>

<template>
    <details class="group text-sm">
        <summary class="flex cursor-pointer list-none items-center gap-3 text-stone-500 focus-visible:outline-2 focus-visible:outline-teal-600 dark:text-stone-400">
            <span class="h-px flex-1 bg-stone-200 dark:bg-stone-800" />
            <span class="flex items-center gap-1">Percakapan diringkas<AppIcon name="chevron" class="size-4! group-open:rotate-180" /></span>
            <span class="h-px flex-1 bg-stone-200 dark:bg-stone-800" />
        </summary>
        <div class="mt-3 space-y-3 rounded-xl border border-stone-200 p-4 dark:border-stone-800">
            <p class="text-stone-500 dark:text-stone-400">
                Pesan di atas diganti ringkasan ini saat dikirim ke model, dari {{ formatTokens(summary.tokens_before) }} menjadi {{ formatTokens(summary.tokens_after) }} token. Ditulis oleh {{ summary.model }}{{ summary.is_local ? ', dan hanya dibaca model lokal' : '' }}.
            </p>
            <!-- eslint-disable-next-line vue/no-v-html -- sudah disaring oleh toSafeHtml -->
            <div class="markdown" v-html="html" />
        </div>
    </details>
</template>
