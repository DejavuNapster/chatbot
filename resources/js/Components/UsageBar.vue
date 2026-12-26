<script setup>
defineProps({
    label: { type: String, required: true },
    /** Bagian yang terisi, dari 0 sampai 100. */
    percent: { type: Number, required: true },
    isWarning: { type: Boolean, default: false },
});
</script>

<template>
    <div class="h-1.5 overflow-hidden rounded-full bg-stone-200 dark:bg-stone-700" role="meter" :aria-label="label" :aria-valuenow="percent" aria-valuemin="0" aria-valuemax="100">
        <div class="h-full rounded-full" :class="isWarning ? 'bg-amber-600 dark:bg-amber-500' : 'bg-teal-600 dark:bg-teal-500'" :style="{ width: `${percent}%` }" />
    </div>
</template>
