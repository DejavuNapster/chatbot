<script setup>
import { nextTick, ref, useId, useTemplateRef } from 'vue';

defineProps({
    label: { type: String, required: true },
    /** Arah bukanya: "up" untuk tombol di bagian bawah layar. */
    opens: { type: String, default: 'down' },
    disabled: { type: Boolean, default: false },
    buttonClass: { type: [String, Array], default: '' },
});

const id = useId();
const root = useTemplateRef('root');
const toggle = useTemplateRef('toggle');
const list = useTemplateRef('list');
const isOpen = ref(false);

const items = () => [...list.value.querySelectorAll('[role^=menuitem]')];

async function open() {
    isOpen.value = true;
    await nextTick();
    items()[0]?.focus();
}

function close() {
    isOpen.value = false;
    toggle.value.focus();
}

function move(step) {
    const all = items();

    all.at((all.indexOf(document.activeElement) + step) % all.length).focus();
}

function closeWhenLeaving({ relatedTarget }) {
    if (!root.value.contains(relatedTarget)) {
        isOpen.value = false;
    }
}
</script>

<template>
    <div ref="root" class="relative" @focusout="closeWhenLeaving">
        <button ref="toggle" type="button" :class="buttonClass" aria-haspopup="menu" :aria-expanded="isOpen" :aria-controls="id" :aria-label="label" :disabled="disabled" @click="isOpen ? close() : open()">
            <slot name="button" />
        </button>
        <div
            v-if="isOpen"
            :id="id"
            ref="list"
            class="absolute left-0 z-30 min-w-48 rounded-xl border border-stone-200 bg-white p-1.5 shadow-lg dark:border-stone-700 dark:bg-stone-900"
            :class="opens === 'up' ? 'bottom-full mb-1.5' : 'top-full mt-1.5'"
            role="menu"
            :aria-label="label"
            tabindex="-1"
            @click="isOpen = false"
            @keydown.esc.stop="close"
            @keydown.down.prevent="move(1)"
            @keydown.up.prevent="move(-1)"
        >
            <slot />
        </div>
    </div>
</template>
