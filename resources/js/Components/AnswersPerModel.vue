<script setup>
import { computed } from 'vue';
import { foldModels } from '../lib/panel';

const props = defineProps({ models: { type: Array, required: true } });

const rows = computed(() => foldModels(props.models));
const highest = computed(() => Math.max(1, ...rows.value.map(({ answers }) => answers)));
</script>

<template>
    <section class="panel-card" aria-labelledby="judul-model">
        <h2 id="judul-model" class="font-semibold">Jawaban per model</h2>
        <ul v-if="rows.length" class="space-y-3">
            <li v-for="{ name, answers } in rows" :key="name" class="space-y-1 text-sm">
                <p class="truncate" :title="name">{{ name }}</p>
                <p class="flex items-center gap-2">
                    <span class="h-2.5 rounded-r bg-teal-600 dark:bg-teal-500" :style="{ width: `calc((100% - 3rem) * ${answers / highest})` }" aria-hidden="true" />
                    <span class="font-medium tabular-nums">{{ answers.toLocaleString('id-ID') }}<span class="sr-only"> jawaban</span></span>
                </p>
            </li>
        </ul>
        <p v-else class="text-sm text-stone-500 dark:text-stone-400">Belum ada jawaban dalam 30 hari ini.</p>
    </section>
</template>
