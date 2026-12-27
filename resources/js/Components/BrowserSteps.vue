<script setup>
import { computed } from 'vue';
import { describeStep } from '../lib/browser';
import AppIcon from './AppIcon.vue';
import RevealedText from './RevealedText.vue';

const props = defineProps({ steps: { type: Array, required: true } });

const sites = computed(() => [...new Set(props.steps.map(({ site }) => site).filter(Boolean))].join(', '));
</script>

<template>
    <details class="group/steps text-sm text-stone-500 dark:text-stone-400">
        <summary class="flex cursor-pointer list-none items-center gap-1 rounded break-words hover:text-stone-700 dark:hover:text-stone-200 [&::-webkit-details-marker]:hidden">
            Memakai browser: {{ steps.length }} langkah di {{ sites }}<AppIcon name="chevron" class="size-4! transition-transform group-open/steps:rotate-180" />
        </summary>
        <ol class="mt-1 list-decimal space-y-0.5 pl-6">
            <li v-for="step in steps" :key="step.id" class="break-all"><RevealedText :text="describeStep(step)" /></li>
        </ol>
    </details>
</template>
