<script setup>
import { onMounted, ref } from 'vue';
import { post, RequestFailed } from '../lib/http';
import ImportedSkill from './ImportedSkill.vue';
import RevealedText from './RevealedText.vue';

const props = defineProps({
    skills: { type: Array, required: true },
    /** Berkas (`file`) atau tautan GitHub (`url`) yang sudah dipilih di obrolan. Isinya langsung dibaca. */
    source: { type: Object, default: null },
});

const emit = defineEmits(['saved', 'close']);

const text = ref('');
const link = ref('');
const found = ref([]);
/** Skill di sebuah repo, kalau tautannya berisi lebih dari satu. */
const choices = ref([]);
const isReading = ref(false);
const problem = ref('');

async function load(request) {
    isReading.value = true;
    problem.value = '';

    try {
        const { skills, choices: offered = [] } = await (await request()).json();
        found.value = skills.map((skill, id) => ({ id, skill }));
        choices.value = offered;
    } catch (error) {
        problem.value = error instanceof RequestFailed ? error.message : 'Berkasnya gagal dibaca. Coba lagi.';
    } finally {
        isReading.value = false;
    }
}

function read(field, value) {
    const body = new FormData();
    body.append(field, value);

    return load(() => post('/skills/preview', body));
}

const download = (url) => load(() => post('/skills/download', { url }));

function readFile(event) {
    const [file] = event.target.files;
    event.target.value = '';

    if (file) {
        read('file', file);
    }
}

function finish(id, name) {
    if (name) {
        emit('saved', name);
    }

    found.value = found.value.filter((item) => item.id !== id);

    if (!found.value.length) {
        emit('close');
    }
}

onMounted(() => {
    if (props.source?.file) {
        read('file', props.source.file);
    } else if (props.source?.url) {
        download(props.source.url);
    }
});
</script>

<template>
    <div v-if="found.length" class="space-y-4">
        <p class="text-sm text-stone-600 dark:text-stone-400">Baca dulu isinya, karena model akan menuruti langkah ini. Belum ada yang tersimpan.</p>
        <ul class="space-y-4">
            <ImportedSkill v-for="{ id, skill } in found" :key="id" :skill="skill" :skills="skills" @done="finish(id, $event)" />
        </ul>
    </div>
    <div v-else-if="choices.length" class="space-y-3">
        <p class="text-sm">Ada {{ choices.length }} skill di repo ini. Pilih yang ingin dipasang.</p>
        <ul class="flex flex-wrap gap-2" :aria-busy="isReading">
            <li v-for="choice in choices" :key="choice.url" class="max-w-full">
                <button type="button" class="button max-w-full truncate" :disabled="isReading" @click="download(choice.url)"><RevealedText :text="choice.name" /></button>
            </li>
        </ul>
        <p v-if="problem" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ problem }}</p>
        <div class="flex items-center justify-end gap-3">
            <p v-if="isReading" class="animate-pulse text-sm text-stone-600 dark:text-stone-400" role="status">Mengambil…</p>
            <button type="button" class="button" @click="emit('close')">Batal</button>
        </div>
    </div>
    <div v-else-if="source" class="flex flex-wrap items-center gap-3 text-sm">
        <p v-if="problem" class="min-w-0 flex-1 basis-56 text-red-700 dark:text-red-400" role="alert">{{ problem }}</p>
        <p v-else class="min-w-0 flex-1 basis-56 animate-pulse text-stone-600 dark:text-stone-400" role="status">{{ source.url ? 'Mengambil dari GitHub…' : `Membaca ${source.file.name}…` }}</p>
        <button v-if="problem && source.url" type="button" class="button" @click="download(source.url)">Coba lagi</button>
        <button type="button" class="button" @click="emit('close')">{{ problem ? 'Tutup' : 'Batal' }}</button>
    </div>
    <div v-else class="space-y-4">
        <div class="flex flex-wrap items-center gap-3">
            <label class="button cursor-pointer focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-teal-600">
                {{ isReading ? 'Membaca…' : 'Pilih berkas' }}<input type="file" class="sr-only" accept=".md,.zip,.skill,.txt" :disabled="isReading" @change="readFile" />
            </label>
            <p class="min-w-0 flex-1 basis-56 text-sm text-stone-600 dark:text-stone-400">SKILL.md, atau zip berisi satu atau beberapa folder skill.</p>
        </div>
        <form class="space-y-1" @submit.prevent="download(link)">
            <label class="text-sm font-medium" for="tautan-skill">Atau tautan GitHub</label>
            <div class="flex gap-2">
                <input id="tautan-skill" v-model="link" class="field" type="url" placeholder="https://github.com/anthropics/skills" spellcheck="false" />
                <button class="button" :disabled="isReading || !link.trim()">Ambil</button>
            </div>
        </form>
        <form class="space-y-3" @submit.prevent="read('text', text)">
            <label class="block space-y-1">
                <span class="text-sm font-medium">Atau tempel isi SKILL.md</span>
                <textarea v-model="text" class="field field-sizing-content max-h-96 min-h-24 font-mono" spellcheck="false" placeholder="---&#10;name: ringkas-rapat&#10;description: Dipakai saat saya minta notulen diringkas&#10;---&#10;1. Baca notulennya." />
            </label>
            <p v-if="problem" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ problem }}</p>
            <div class="flex justify-end gap-2">
                <button class="button button-primary" :disabled="isReading || !text.trim()">Periksa isinya</button>
                <button type="button" class="button" @click="emit('close')">Batal</button>
            </div>
        </form>
    </div>
</template>
