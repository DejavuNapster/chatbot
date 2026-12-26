<script setup>
import { computed, onMounted, ref, useTemplateRef } from 'vue';

const text = defineModel({ type: String, required: true });

const props = defineProps({
    /** Yang akan hilang kalau pesan ini dikirim. Kosong kalau tidak perlu ditanyakan. */
    warning: { type: String, required: true },
    problem: { type: String, default: '' },
    /** Benar kalau percakapannya sedang bekerja, jadi belum boleh diubah. */
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['send', 'cancel']);

const field = useTemplateRef('field');
const isConfirming = ref(false);
const canSend = computed(() => !props.busy && text.value.trim() !== '');

onMounted(() => {
    field.value.focus();
    field.value.setSelectionRange(text.value.length, text.value.length);
});

function send() {
    if (!canSend.value) {
        return;
    }

    if (props.warning && !isConfirming.value) {
        isConfirming.value = true;

        return;
    }

    emit('send');
}

function onKeydown(event) {
    // Enter saat memilih kata di keyboard berprediksi tidak boleh mengirim pesan.
    if (event.key === 'Enter' && !event.isComposing && !event.shiftKey && !event.ctrlKey && !event.altKey && !event.metaKey) {
        event.preventDefault();

        // Enter kedua tidak boleh melewati peringatannya tanpa sengaja.
        if (!isConfirming.value) {
            send();
        }
    }
}
</script>

<template>
    <form class="w-full space-y-3 rounded-2xl bg-stone-200/70 p-3 dark:bg-stone-800" @submit.prevent="send" @keydown.esc.prevent="$emit('cancel')">
        <textarea
            ref="field"
            v-model="text"
            class="field-sizing-content block max-h-80 min-h-11 w-full resize-none rounded-xl border border-stone-300 bg-white px-3 py-2 outline-none focus-visible:border-teal-600 dark:border-stone-600 dark:bg-stone-900"
            rows="1"
            aria-label="Ubah pesan"
            @keydown="onKeydown"
            @input="isConfirming = false"
        />
        <p v-if="problem" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ problem }}</p>
        <p v-if="isConfirming" class="text-sm" role="alert">{{ warning }}</p>
        <div class="flex justify-end gap-2">
            <button type="button" class="button" @click="$emit('cancel')">Batal</button>
            <button class="button button-primary" :disabled="!canSend">{{ isConfirming ? 'Ya, kirim' : 'Kirim' }}</button>
        </div>
    </form>
</template>
