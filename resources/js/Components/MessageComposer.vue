<script setup>
import { computed, ref, useTemplateRef } from 'vue';
import { post, RequestFailed } from '../lib/http';
import { calledSkill } from '../lib/skill';
import AppIcon from './AppIcon.vue';
import SkillMenu from './SkillMenu.vue';

const props = defineProps({
    model: { type: Object, default: null },
    skills: { type: Array, required: true },
    limits: { type: Object, required: true },
    busy: { type: Boolean, default: false },
    stopping: { type: Boolean, default: false },
    /** Mengembalikan pesan kesalahan kalau pesan tidak sempat terkirim. */
    submit: { type: Function, required: true },
});

defineEmits(['stop']);

const text = ref('');
const files = ref([]);
const problem = ref('');
const picker = useTemplateRef('picker');
const menu = useTemplateRef('menu');
const field = useTemplateRef('field');
let nextKey = 0;

const hasUnreadableImage = computed(
    () => props.model && !props.model.supports_images && files.value.some(({ upload }) => upload?.kind === 'image'),
);

/** Skill khusus lokal yang dipanggil saat model online dipilih. */
const withheldSkill = computed(() => {
    const skill = props.model && !props.model.is_local ? calledSkill(text.value, props.skills) : null;

    return skill?.local_only ? skill : null;
});

const canSend = computed(
    () =>
        props.model &&
        !props.busy &&
        !hasUnreadableImage.value &&
        !withheldSkill.value &&
        text.value.trim() !== '' &&
        files.value.every(({ upload }) => upload !== null),
);

function pick(event) {
    const chosen = Array.from(event.target.files);
    event.target.value = '';
    problem.value = '';

    if (files.value.length + chosen.length > props.limits.maxPerMessage) {
        problem.value = `Maksimal ${props.limits.maxPerMessage} file per pesan.`;

        return;
    }

    chosen.forEach(uploadFile);
}

async function uploadFile(file) {
    const key = nextKey++;
    files.value.push({ key, name: file.name, upload: null, error: '' });

    const update = (changes) => {
        files.value = files.value.map((entry) => (entry.key === key ? { ...entry, ...changes } : entry));
    };

    if (file.size > props.limits.maxKilobytes * 1024) {
        update({ error: `Ukuran file melebihi ${Math.floor(props.limits.maxKilobytes / 1024)} MB.` });

        return;
    }

    const form = new FormData();
    form.append('file', file);

    try {
        const response = await post('/uploads', form);
        update({ upload: await response.json() });
    } catch (error) {
        update({ error: error instanceof RequestFailed ? error.message : 'File gagal diunggah.' });
    }
}

function remove(key) {
    files.value = files.value.filter((entry) => entry.key !== key);
}

async function send() {
    if (!canSend.value) {
        return;
    }

    const draft = { text: text.value, files: files.value };
    text.value = '';
    files.value = [];
    problem.value = '';

    const error = await props.submit({ text: draft.text, uploads: draft.files.map(({ upload }) => upload) });

    if (error) {
        text.value = draft.text;
        files.value = draft.files;
        problem.value = error;
    }
}

function onKeydown(event) {
    // Enter saat memilih kata di keyboard berprediksi tidak boleh mengirim pesan.
    if (event.isComposing || event.shiftKey || event.ctrlKey || event.altKey || event.metaKey) {
        return;
    }

    menu.value.onKeydown(event);

    if (event.key === 'Enter' && !event.defaultPrevented) {
        event.preventDefault();
        send();
    }
}
</script>

<template>
    <form class="space-y-2" @submit.prevent="send">
        <p v-if="hasUnreadableImage" class="text-sm text-amber-700 dark:text-amber-400" role="alert">Model {{ model.name }} tidak bisa membaca gambar. Pilih model lain atau hapus gambarnya.</p>
        <p v-if="withheldSkill" class="text-sm text-amber-700 dark:text-amber-400" role="alert">Skill “{{ withheldSkill.name }}” hanya untuk model lokal. Pilih model lokal untuk memakainya.</p>
        <p v-if="problem" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ problem }}</p>

        <SkillMenu ref="menu" v-model="text" :skills="skills" />

        <!-- Menjadi patokan rincian konteks di layar kecil. -->
        <div class="relative rounded-3xl border border-stone-300 bg-white shadow-sm transition-colors focus-within:border-stone-400 dark:border-stone-700 dark:bg-stone-900 dark:focus-within:border-stone-500" @click.self="field.focus()">
            <ul v-if="files.length" class="flex flex-wrap gap-2 px-4 pt-4">
                <li v-for="file in files" :key="file.key" class="max-w-72 rounded-xl border border-stone-200 bg-stone-50 px-3 py-1.5 text-sm dark:border-stone-700 dark:bg-stone-800">
                    <div class="flex items-center gap-2">
                        <span class="truncate">{{ file.name }}</span>
                        <span v-if="!file.upload && !file.error" class="text-stone-500 dark:text-stone-400">Mengunggah…</span>
                        <button type="button" class="-mr-1 ml-auto rounded p-0.5 text-stone-500 hover:text-stone-900 dark:hover:text-stone-100" :aria-label="`Hapus ${file.name}`" @click="remove(file.key)"><AppIcon name="close" class="size-3.5!" /></button>
                    </div>
                    <p v-if="file.error" class="text-red-700 dark:text-red-400">{{ file.error }}</p>
                    <p v-else-if="file.upload?.is_truncated" class="text-amber-700 dark:text-amber-400">Terlalu panjang, hanya bagian awal yang dibaca.</p>
                </li>
            </ul>

            <textarea
                ref="field"
                v-model="text"
                class="field-sizing-content block max-h-60 min-h-14 w-full resize-none bg-transparent px-5 pt-4 pb-1 outline-none placeholder:text-stone-500 dark:placeholder:text-stone-400"
                rows="1"
                :placeholder="skills.length ? 'Tulis pesan, atau / untuk memakai skill…' : 'Tulis pesan…'"
                aria-label="Pesan"
                aria-autocomplete="list"
                :aria-controls="menu?.listId"
                :aria-activedescendant="menu?.activeOption"
                autofocus
                @keydown="onKeydown"
            />

            <div class="flex items-center gap-1 p-2.5 pt-1">
                <input ref="picker" type="file" class="hidden" multiple :accept="limits.extensions.map((extension) => `.${extension}`).join(',')" @change="pick" />
                <button type="button" class="icon-button size-9! rounded-full!" :disabled="busy" aria-label="Tambah file" title="Tambah file" @click="picker.click()"><AppIcon name="plus" /></button>
                <slot name="start" />
                <span class="flex-1" />
                <slot />
                <button
                    v-if="busy"
                    type="button"
                    class="grid size-9 shrink-0 place-items-center rounded-full bg-stone-800 text-white hover:bg-stone-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600 disabled:opacity-50 dark:bg-stone-200 dark:text-stone-900 dark:hover:bg-white"
                    :disabled="stopping"
                    :aria-label="stopping ? 'Menghentikan…' : 'Stop'"
                    :title="stopping ? 'Menghentikan…' : 'Stop'"
                    @click="$emit('stop')"
                >
                    <span class="size-3 rounded-xs bg-current" :class="{ 'animate-pulse': stopping }" />
                </button>
                <button
                    v-else
                    type="submit"
                    class="grid size-9 shrink-0 place-items-center rounded-full bg-teal-700 text-white hover:bg-teal-800 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-teal-600 disabled:bg-stone-200 disabled:text-stone-500 dark:bg-teal-600 dark:hover:bg-teal-700 dark:disabled:bg-stone-800"
                    :disabled="!canSend"
                    aria-label="Kirim"
                    title="Kirim"
                >
                    <AppIcon name="send" />
                </button>
            </div>
        </div>
    </form>
</template>
