<script setup>
import { computed, onMounted, ref } from 'vue';
import { get } from '../lib/http';
import { describeLimit } from '../lib/usage';
import UsageBar from './UsageBar.vue';

const props = defineProps({ driver: { type: String, required: true } });

const note = ref('Memeriksa kuota…');
const limits = ref([]);
const shown = computed(() => limits.value.map((limit) => describeLimit(limit)));

onMounted(async () => {
    try {
        const { usage } = await get(`/settings/accounts/${props.driver}/usage`);

        limits.value = usage ?? [];
        // Claude Code hanya melaporkannya bersama jawaban.
        note.value = usage ? '' : props.driver === 'claude-subscription' ? 'Kuota tampil setelah Claude menjawab satu pesan.' : 'Kuota belum bisa diperiksa.';
    } catch (error) {
        note.value = error.message;
    }
});
</script>

<template>
    <div class="space-y-3 text-sm">
        <p v-if="note" class="text-stone-500 dark:text-stone-400" role="status">{{ note }}</p>
        <div v-for="{ label, percent, reset } in shown" :key="label" class="space-y-1">
            <p class="flex justify-between gap-3">
                <span>{{ label }}</span>
                <span class="tabular-nums">{{ percent }}% tersisa</span>
            </p>
            <UsageBar :label="`${label} tersisa`" :percent="percent" :is-warning="percent < 15" />
            <p class="text-xs text-stone-500 dark:text-stone-400">{{ reset }}</p>
        </div>
    </div>
</template>
