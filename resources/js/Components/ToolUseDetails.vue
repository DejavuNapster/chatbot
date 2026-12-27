<script setup>
import { computed } from 'vue';
import { describeToolUse } from '../lib/tools';
import RevealedText from './RevealedText.vue';

const props = defineProps({ use: { type: Object, required: true } });

const state = computed(() => describeToolUse(props.use));
</script>

<template>
    <div class="space-y-3">
        <!-- Isiannya selalu tampil utuh, supaya pengguna tahu persis apa yang dikirim ke servernya. -->
        <dl v-if="use.arguments.length" class="space-y-2">
            <div v-for="argument in use.arguments" :key="argument.name">
                <dt class="text-xs text-stone-500 dark:text-stone-400"><RevealedText :text="argument.name" /></dt>
                <dd class="rounded bg-stone-100 px-3 py-2 font-mono text-xs dark:bg-stone-800"><RevealedText :text="argument.text" /></dd>
            </div>
        </dl>
        <p v-else class="text-stone-500 dark:text-stone-400">Tanpa isian.</p>
        <template v-if="state.hasOutput">
            <pre v-if="use.output" class="max-h-80 overflow-y-auto rounded border border-stone-200 px-3 py-2 font-mono text-xs dark:border-stone-800" tabindex="0" aria-label="Hasil alat"><RevealedText :text="use.output" /></pre>
            <p v-else class="text-stone-500 dark:text-stone-400">Tidak ada tulisan yang dihasilkan.</p>
        </template>
    </div>
</template>
