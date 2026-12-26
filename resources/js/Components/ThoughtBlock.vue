<script setup>
import { computed } from 'vue';
import { toSafeHtml } from '../lib/markdown';
import { thoughtLabel } from '../lib/thought';
import AppIcon from './AppIcon.vue';

const props = defineProps({
    /** Lihat thoughtLabel di lib/thought.js. */
    thinking: { type: Object, required: true },
});

const isOpen = defineModel('open', { type: Boolean, default: false });

const label = computed(() => thoughtLabel(props.thinking));
// Isinya bertambah terus selama model berpikir, jadi hanya diolah kalau sedang dibaca.
const html = computed(() => (isOpen.value ? toSafeHtml(props.thinking.text) : ''));
</script>

<template>
    <p v-if="thinking.text === ''" class="text-sm text-stone-500 dark:text-stone-400">{{ label }}</p>
    <details v-else :open="isOpen" class="group/thought text-sm open:pb-2 text-stone-500 dark:text-stone-400" @toggle="isOpen = $event.target.open">
        <summary class="inline-flex cursor-pointer list-none items-center gap-1 rounded hover:text-stone-900 focus-visible:outline-2 focus-visible:outline-teal-600 dark:hover:text-stone-100">
            <span :class="{ 'animate-pulse': thinking.isActive }">{{ label }}</span>
            <AppIcon name="chevron" class="size-4! group-open/thought:rotate-180" />
        </summary>
        <!-- eslint-disable-next-line vue/no-v-html -- sudah disaring oleh toSafeHtml -->
        <div class="markdown mt-2 border-l-2 border-stone-200 pl-4 dark:border-stone-700" v-html="html" />
    </details>
</template>
