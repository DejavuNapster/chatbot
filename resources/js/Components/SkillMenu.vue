<script setup>
import { computed, nextTick, ref, useId, watch } from 'vue';
import { suggestSkills } from '../lib/skill';

const props = defineProps({ skills: { type: Array, required: true } });

/** Isi kolom pesan. Daftarnya terbuka selama pengguna mengetik nama jurus setelah garis miring. */
const text = defineModel({ type: String, required: true });

const listId = useId();
const activeId = ref(null);

/** Tulisan saat daftarnya ditutup atau sebuah jurus dipilih. Daftarnya terbuka lagi kalau tulisan itu dihapus. */
const dismissedAt = ref(null);

const options = computed(() => (dismissedAt.value !== null && text.value.startsWith(dismissedAt.value) ? [] : suggestSkills(text.value, props.skills)));
const activeOption = computed(() => (options.value.some(({ id }) => id === activeId.value) ? optionId(activeId.value) : undefined));

watch(text, (value) => {
    if (!value.startsWith('/')) {
        dismissedAt.value = null;
    }
});

watch(options, ([first]) => {
    if (activeOption.value === undefined) {
        activeId.value = first?.id ?? null;
    }
});

function optionId(skillId) {
    return `${listId}-${skillId}`;
}

async function move(step) {
    const position = options.value.findIndex(({ id }) => id === activeId.value) + step;
    activeId.value = options.value.at(position % options.value.length).id;
    await nextTick();
    document.getElementById(activeOption.value)?.scrollIntoView({ block: 'nearest' });
}

function choose(skillId) {
    text.value = `/${options.value.find(({ id }) => id === skillId).name} `;
    dismissedAt.value = text.value;
}

const KEYS = {
    ArrowDown: () => move(1),
    ArrowUp: () => move(-1),
    Enter: () => choose(activeId.value),
    Tab: () => choose(activeId.value),
    Escape: () => (dismissedAt.value = text.value),
};

function onKeydown(event) {
    if (options.value.length > 0 && event.key in KEYS) {
        event.preventDefault();
        KEYS[event.key]();
    }
}

defineExpose({ onKeydown, listId, activeOption });
</script>

<template>
    <ul
        v-if="options.length"
        :id="listId"
        class="max-h-60 overflow-y-auto rounded-xl border border-stone-200 bg-white p-2 shadow-sm dark:border-stone-800 dark:bg-stone-900"
        role="listbox"
        aria-label="Jurus"
        @mousedown.prevent
    >
        <li
            v-for="skill in options"
            :id="optionId(skill.id)"
            :key="skill.id"
            class="cursor-pointer rounded-lg px-3 py-1.5 text-sm"
            :class="{ 'bg-stone-100 dark:bg-stone-800': skill.id === activeId }"
            role="option"
            :aria-selected="skill.id === activeId"
            @mousemove="activeId = skill.id"
            @click="choose(skill.id)"
        >
            <span class="font-medium">{{ skill.name }}</span>
            <span v-if="skill.local_only" class="text-amber-700 dark:text-amber-400"> · hanya model lokal</span>
            <span class="block truncate text-stone-500 dark:text-stone-400">{{ skill.when_to_use }}</span>
        </li>
    </ul>
</template>
