<script setup>
import { computed, ref } from 'vue';
import { axisMaximum, formatDay } from '../lib/panel';

const props = defineProps({ days: { type: Array, required: true } });

const maximum = computed(() => axisMaximum(props.days.map(({ answers }) => answers)));
const total = computed(() => props.days.reduce((sum, { answers }) => sum + answers, 0));
const active = ref(null);

const height = (answers) => `${(answers / maximum.value) * 100}%`;

// Dihitung mundur dari hari ini, supaya hari ini selalu berlabel.
const labels = computed(() => props.days.map((day, index) => ({ ...day, index })).filter(({ index }) => (props.days.length - 1 - index) % 7 === 0));
const center = (index) => ((index + 0.5) / props.days.length) * 100;
</script>

<template>
    <section class="panel-card" aria-labelledby="judul-harian">
        <header class="flex flex-wrap items-baseline justify-between gap-2">
            <h2 id="judul-harian" class="font-semibold">Jawaban per hari</h2>
            <p class="text-sm text-stone-500 dark:text-stone-400">{{ total.toLocaleString('id-ID') }} jawaban dalam {{ days.length }} hari</p>
        </header>

        <div class="flex gap-2 pt-2" aria-hidden="true">
            <div class="flex h-44 w-6 flex-col justify-between text-right text-xs leading-none text-stone-500 tabular-nums dark:text-stone-400">
                <span class="-translate-y-1/2">{{ maximum }}</span><span>{{ maximum / 2 }}</span><span class="translate-y-1/2">0</span>
            </div>
            <div class="min-w-0 flex-1">
                <div class="relative h-44 border-b border-stone-300 dark:border-stone-700" @pointerleave="active = null">
                    <div class="absolute inset-x-0 top-0 border-t border-stone-200 dark:border-stone-800" />
                    <div class="absolute inset-x-0 top-1/2 border-t border-stone-200 dark:border-stone-800" />
                    <div class="relative flex h-full gap-0.5">
                        <div v-for="(day, index) in days" :key="day.date" class="flex h-full flex-1 items-end justify-center" @pointerenter="active = index">
                            <div class="w-full max-w-6 rounded-t bg-teal-600 dark:bg-teal-500" :class="{ 'opacity-40': active !== null && active !== index }" :style="{ height: height(day.answers) }" />
                        </div>
                    </div>
                    <p
                        v-if="active !== null"
                        class="pointer-events-none absolute bottom-full mb-1.5 -translate-x-1/2 rounded-lg bg-stone-900 px-2.5 py-1.5 text-xs whitespace-nowrap text-white dark:bg-stone-100 dark:text-stone-900"
                        :style="{ left: `clamp(4rem, ${center(active)}%, calc(100% - 4rem))` }"
                    >
                        <span class="font-semibold">{{ days[active].answers }} jawaban</span> · {{ formatDay(days[active].date) }}
                    </p>
                </div>
                <div class="relative mt-1.5 h-4 text-xs text-stone-500 dark:text-stone-400">
                    <span v-for="{ date, index } in labels" :key="date" class="absolute whitespace-nowrap" :class="index === days.length - 1 ? 'right-0' : '-translate-x-1/2'" :style="index === days.length - 1 ? {} : { left: `${center(index)}%` }">{{ formatDay(date) }}</span>
                </div>
            </div>
        </div>

        <details class="text-sm">
            <summary class="w-fit cursor-pointer text-stone-500 dark:text-stone-400">Lihat angkanya</summary>
            <table class="mt-2 w-full max-w-xs">
                <thead class="text-left text-stone-500 dark:text-stone-400">
                    <tr>
                        <th class="py-1 font-medium">Tanggal</th>
                        <th class="py-1 text-right font-medium">Jawaban</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="day in days.filter(({ answers }) => answers > 0).reverse()" :key="day.date" class="border-t border-stone-200 dark:border-stone-800">
                        <td class="py-1">{{ formatDay(day.date, { dateStyle: 'long' }) }}</td>
                        <td class="py-1 text-right tabular-nums">{{ day.answers }}</td>
                    </tr>
                </tbody>
            </table>
        </details>
    </section>
</template>
