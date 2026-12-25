<script setup>
defineProps({
    lines: { type: Array, required: true },
});

const TYPES = {
    add: { sign: '+', style: 'bg-teal-600/10 text-teal-900 dark:text-teal-200' },
    remove: { sign: '−', style: 'bg-red-600/10 text-red-900 dark:text-red-200' },
    same: { sign: ' ', style: '' },
    gap: { sign: '⋯', style: 'text-stone-500' },
};
</script>

<template>
    <div class="rounded border border-stone-200 py-1 font-mono text-xs dark:border-stone-800">
        <p v-for="(line, index) in lines" :key="index" class="flex gap-2 px-2 py-0.5" :class="TYPES[line.type].style">
            <span class="shrink-0 select-none">{{ TYPES[line.type].sign }}</span>
            <span class="min-w-0 break-words whitespace-pre-wrap"
                ><slot :text="line.text">{{ line.text }}</slot></span
            >
        </p>
    </div>
</template>
