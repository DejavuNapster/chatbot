<script setup>
import { computed, nextTick, ref, useId, useTemplateRef } from 'vue';
import { effortNote, EFFORTS } from '../lib/models';
import { matches } from '../lib/search';
import AppIcon from './AppIcon.vue';

const props = defineProps({
    /** Lihat toFamilies di lib/models.js. */
    families: { type: Array, required: true },
    selected: { type: Object, default: null },
    effort: { type: String, default: null },
    /** Arah bukanya: "up" kalau tombolnya di bagian bawah layar. */
    opens: { type: String, default: 'down' },
});

const emit = defineEmits(['choose', 'choose-effort']);

const id = useId();
const root = useTemplateRef('root');
const toggle = useTemplateRef('toggle');
const field = useTemplateRef('field');

const isOpen = ref(false);
const showsExtra = ref(false);
const search = ref('');
const activeKey = ref(null);

const current = computed(() => props.selected?.name ?? 'Pilih model');
const found = computed(() => props.families.filter(({ name, provider }) => matches(search.value, name, provider)));
const extraCount = computed(() => found.value.filter(({ isExtra }) => isExtra).length);
const groups = computed(() =>
    Object.entries(
        Object.groupBy(
            // Yang dicari selalu tampil, supaya model lama tetap mudah ditemukan.
            found.value.filter(({ isExtra }) => !isExtra || showsExtra.value || search.value !== ''),
            ({ provider }) => provider,
        ),
    ),
);
const options = computed(() => groups.value.flatMap(([, families]) => families));

const optionId = (key) => `${id}-${props.families.findIndex((family) => family.key === key)}`;

async function activate(key, block = 'nearest') {
    activeKey.value = key ?? null;
    await nextTick();
    document.getElementById(optionId(activeKey.value))?.scrollIntoView({ block });
}

async function open() {
    search.value = '';
    showsExtra.value = props.selected?.isExtra ?? false;
    isOpen.value = true;
    await activate(props.selected?.key ?? options.value[0]?.key, 'center');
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
    const position = options.value.findIndex(({ key }) => key === activeKey.value) + step;

    activate(options.value[Math.min(Math.max(position, 0), options.value.length - 1)]?.key);
}

function choose(key) {
    const family = options.value.find((option) => option.key === key);

    if (family) {
        emit('choose', family);
        close();
    }
}
</script>

<template>
    <div ref="root" class="relative min-w-0" @focusout="closeWhenLeaving">
        <button
            ref="toggle"
            type="button"
            class="flex w-full items-center gap-1 rounded-lg px-2.5 py-1.5 text-left text-sm text-stone-600 transition-colors hover:bg-stone-200/70 hover:text-stone-900 focus-visible:outline-2 focus-visible:outline-teal-600 dark:text-stone-400 dark:hover:bg-stone-800 dark:hover:text-stone-100"
            aria-haspopup="dialog"
            :aria-expanded="isOpen"
            :aria-label="`Model: ${current}${effort ? `, effort ${EFFORTS[effort]}` : ''}`"
            @mousedown.prevent
            @click="isOpen ? close() : open()"
        >
            <span class="max-w-52 min-w-0 truncate">{{ current }}</span>
            <span v-if="effort" class="shrink-0 text-stone-500 max-sm:hidden">{{ EFFORTS[effort] }}</span>
            <AppIcon name="chevron" class="size-4! text-stone-500" />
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
                    :aria-activedescendant="activeKey === null ? undefined : optionId(activeKey)"
                    @input="activate(options[0]?.key)"
                    @keydown.down.prevent="move(1)"
                    @keydown.up.prevent="move(-1)"
                    @keydown.enter.prevent="choose(activeKey)"
                />
            </div>

            <!-- Kalau dibuka ke bawah dari tengah layar, tempatnya hanya setengah layar. -->
            <div class="overflow-y-auto px-2 pb-2" :class="opens === 'up' ? 'max-h-72' : 'max-h-[clamp(8rem,calc(50dvh-13.5rem),18rem)]'" @mousedown.prevent>
                <div :id="`${id}-daftar`" role="listbox" aria-label="Model">
                    <div v-for="[provider, group] in groups" :key="provider" role="group" :aria-label="provider">
                        <p class="sticky top-0 bg-white px-3 py-1.5 text-xs font-medium text-stone-500 dark:bg-stone-900 dark:text-stone-400" aria-hidden="true">{{ provider }}</p>
                        <div
                            v-for="family in group"
                            :id="optionId(family.key)"
                            :key="family.key"
                            class="flex cursor-pointer scroll-mt-8 items-center gap-2 rounded-lg px-3 py-1.5 text-sm"
                            :class="{ 'bg-stone-100 dark:bg-stone-800': family.key === activeKey, 'font-medium': family.key === selected?.key }"
                            role="option"
                            :aria-selected="family.key === selected?.key"
                            @mousemove="activeKey = family.key"
                            @click="choose(family.key)"
                        >
                            <span class="min-w-0 flex-1 break-words">{{ family.name }}</span>
                            <span v-if="family.key === selected?.key" class="text-teal-700 dark:text-teal-500" aria-hidden="true">✓</span>
                        </div>
                    </div>
                </div>
                <button
                    v-if="extraCount && search === ''"
                    type="button"
                    class="mt-1 flex w-full items-center gap-1 rounded-lg px-3 py-1.5 text-left text-sm text-stone-600 hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-teal-600 dark:text-stone-400 dark:hover:bg-stone-800"
                    :aria-expanded="showsExtra"
                    @click="showsExtra = !showsExtra"
                >
                    <span class="flex-1">{{ showsExtra ? 'Sembunyikan model lama' : `Model lainnya (${extraCount})` }}</span>
                    <AppIcon name="chevron" class="size-4!" :class="{ 'rotate-180': showsExtra }" />
                </button>
                <p v-if="options.length === 0" class="px-3 py-2 text-sm text-stone-500" role="status">Tidak ada model yang cocok.</p>
            </div>

            <fieldset v-if="selected?.levels.length" class="min-w-0 border-t border-stone-200 px-3 py-2.5 dark:border-stone-700" @mousedown.prevent>
                <legend class="sr-only">Effort</legend>
                <p class="flex items-baseline justify-between gap-2 px-2 text-xs text-stone-500 dark:text-stone-400">
                    <span class="min-w-0 truncate font-medium">Effort {{ selected.name }}</span>
                    <span class="shrink-0" :class="{ 'text-amber-700 dark:text-amber-400': !selected.isLocal }">{{ effortNote(selected, effort) }}</span>
                </p>
                <div class="mt-1.5 flex rounded-lg bg-stone-100 p-0.5 dark:bg-stone-800">
                    <label
                        v-for="level in selected.levels"
                        :key="level.effort"
                        class="flex-auto cursor-pointer rounded-md px-1 py-1 text-center text-sm max-sm:text-xs text-stone-600 transition-colors hover:text-stone-900 has-checked:bg-white has-checked:font-medium has-checked:text-stone-900 has-checked:shadow-sm has-focus-visible:outline-2 has-focus-visible:outline-teal-600 dark:text-stone-400 dark:hover:text-stone-100 dark:has-checked:bg-stone-600 dark:has-checked:text-white"
                    >
                        <input type="radio" class="sr-only" :name="`${id}-effort`" :value="level.effort" :checked="level.effort === effort" @change="emit('choose-effort', level.effort)" />
                        {{ EFFORTS[level.effort] }}
                    </label>
                </div>
            </fieldset>
        </div>
    </div>
</template>
