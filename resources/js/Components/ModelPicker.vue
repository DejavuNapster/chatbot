<script setup>
import { computed, nextTick, ref, useId, useTemplateRef } from 'vue';
import { matches } from '../lib/search';

const props = defineProps({
    models: { type: Array, required: true },
    /** Arah bukanya: "up" kalau tombolnya di bagian bawah layar. */
    opens: { type: String, default: 'down' },
});
const selected = defineModel({ type: Number, default: null });

const id = useId();
const root = useTemplateRef('root');
const toggle = useTemplateRef('toggle');
const field = useTemplateRef('field');

const isOpen = ref(false);
const search = ref('');
const activeId = ref(null);

const current = computed(() => props.models.find((model) => model.id === selected.value)?.name ?? 'Pilih model');
const groups = computed(() =>
    Object.entries(
        Object.groupBy(
            props.models.filter(({ name, provider }) => matches(search.value, name, provider)),
            ({ provider }) => provider,
        ),
    ),
);
const options = computed(() => groups.value.flatMap(([, models]) => models));

function optionId(modelId) {
    return `${id}-model-${modelId}`;
}

async function activate(modelId, block = 'nearest') {
    activeId.value = modelId ?? null;
    await nextTick();
    document.getElementById(optionId(activeId.value))?.scrollIntoView({ block });
}

async function open() {
    search.value = '';
    isOpen.value = true;
    await activate(selected.value ?? options.value[0]?.id, 'center');
    field.value.focus();
}

function close() {
    isOpen.value = false;
    toggle.value.focus();
}

function closeWhenLeaving({ relatedTarget }) {
    if (!root.value.contains(relatedTarget)) {
        isOpen.value = false;
    }
}

function move(step) {
    const position = options.value.findIndex((model) => model.id === activeId.value) + step;

    activate(options.value[Math.min(Math.max(position, 0), options.value.length - 1)]?.id);
}

function choose(modelId) {
    if (options.value.some((model) => model.id === modelId)) {
        selected.value = modelId;
        close();
    }
}
</script>

<template>
    <div ref="root" class="relative min-w-0 max-w-64" @focusout="closeWhenLeaving">
        <button
            ref="toggle"
            type="button"
            class="flex w-full items-center gap-1 rounded-lg px-2.5 py-1.5 text-left text-sm text-stone-600 transition-colors hover:bg-stone-200/70 hover:text-stone-900 focus-visible:outline-2 focus-visible:outline-teal-600 dark:text-stone-400 dark:hover:bg-stone-800 dark:hover:text-stone-100"
            aria-haspopup="dialog"
            :aria-expanded="isOpen"
            :aria-label="`Model: ${current}`"
            @mousedown.prevent
            @click="isOpen ? close() : open()"
        >
            <span class="min-w-0 flex-1 truncate">{{ current }}</span>
            <svg class="size-4 shrink-0 text-stone-500" viewBox="0 0 16 16" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path d="m4 6 4 4 4-4" stroke-linecap="round" stroke-linejoin="round" /></svg>
        </button>

        <div
            v-if="isOpen"
            class="absolute -right-11 z-10 w-96 max-w-[calc(100vw-3.5rem)] overflow-hidden rounded-xl border border-stone-200 bg-white shadow-xl dark:border-stone-700 dark:bg-stone-900"
            :class="opens === 'up' ? 'bottom-full mb-2' : 'top-full mt-2'"
            role="dialog"
            aria-label="Pilih model"
            @keydown.esc="close"
        >
            <div class="p-2">
                <input
                    ref="field"
                    v-model="search"
                    type="text"
                    class="field"
                    placeholder="Cari model atau provider…"
                    role="combobox"
                    aria-label="Cari model"
                    aria-autocomplete="list"
                    aria-expanded="true"
                    autocomplete="off"
                    spellcheck="false"
                    :aria-controls="`${id}-daftar`"
                    :aria-activedescendant="activeId === null ? undefined : optionId(activeId)"
                    @input="activate(options[0]?.id)"
                    @keydown.down.prevent="move(1)"
                    @keydown.up.prevent="move(-1)"
                    @keydown.enter.prevent="choose(activeId)"
                />
            </div>

            <div :id="`${id}-daftar`" class="max-h-72 overflow-y-auto px-2 pb-2" role="listbox" aria-label="Model" @mousedown.prevent>
                <div v-for="[provider, group] in groups" :key="provider" role="group" :aria-label="provider">
                    <p class="sticky top-0 bg-white px-3 py-1.5 text-xs font-medium text-stone-500 dark:bg-stone-900 dark:text-stone-400" aria-hidden="true">{{ provider }}</p>
                    <div
                        v-for="model in group"
                        :id="optionId(model.id)"
                        :key="model.id"
                        class="flex cursor-pointer scroll-mt-8 items-center gap-2 rounded-lg px-3 py-1.5 text-sm"
                        :class="{ 'bg-stone-100 dark:bg-stone-800': model.id === activeId, 'font-medium': model.id === selected }"
                        role="option"
                        :aria-selected="model.id === selected"
                        @mousemove="activeId = model.id"
                        @click="choose(model.id)"
                    >
                        <span class="min-w-0 flex-1 break-words">{{ model.name }}</span>
                        <span v-if="model.id === selected" class="text-teal-700 dark:text-teal-500" aria-hidden="true">✓</span>
                    </div>
                </div>
                <p v-if="options.length === 0" class="px-3 py-2 text-sm text-stone-500" role="status">Tidak ada model yang cocok.</p>
            </div>
        </div>
    </div>
</template>
