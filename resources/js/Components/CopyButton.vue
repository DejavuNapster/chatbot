<script setup>
import { onBeforeUnmount, ref } from 'vue';
import AppIcon from './AppIcon.vue';

const props = defineProps({ text: { type: String, required: true } });

const LABELS = { idle: 'Salin', copied: 'Tersalin', failed: 'Gagal menyalin' };
const SHOWN_FOR = 2000;

const state = ref('idle');
let timer = null;

async function copy() {
    try {
        await navigator.clipboard.writeText(props.text);
        state.value = 'copied';
    } catch {
        state.value = 'failed';
    }

    clearTimeout(timer);
    timer = setTimeout(() => (state.value = 'idle'), SHOWN_FOR);
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <button type="button" class="icon-button" aria-label="Salin" :title="LABELS[state]" @click="copy">
        <AppIcon :name="{ idle: 'copy', copied: 'check', failed: 'close' }[state]" class="size-4.5!" />
        <span class="sr-only" role="status">{{ state === 'idle' ? '' : LABELS[state] }}</span>
    </button>
</template>
