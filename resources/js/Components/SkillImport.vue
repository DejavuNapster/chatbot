<script setup>
import { ref } from 'vue';
import { post, RequestFailed } from '../lib/http';
import ImportedSkill from './ImportedSkill.vue';

defineProps({ skills: { type: Array, required: true } });

const emit = defineEmits(['close']);

const text = ref('');
const found = ref([]);
const isReading = ref(false);
const problem = ref('');

async function read(field, value) {
    const body = new FormData();
    body.append(field, value);
    isReading.value = true;
    problem.value = '';

    try {
        const { skills } = await (await post('/skills/preview', body)).json();
        found.value = skills.map((skill, id) => ({ id, skill }));
    } catch (error) {
        problem.value = error instanceof RequestFailed ? error.message : 'Berkasnya gagal dibaca. Coba lagi.';
    } finally {
        isReading.value = false;
    }
}

function readFile(event) {
    const [file] = event.target.files;
    event.target.value = '';

    if (file) {
        read('file', file);
    }
}

function finish(id) {
    found.value = found.value.filter((item) => item.id !== id);

    if (!found.value.length) {
        emit('close');
    }
}
</script>

<template>
    <div v-if="found.length" class="space-y-4">
        <p class="text-sm text-stone-600 dark:text-stone-400">Baca dulu isinya, karena model akan menuruti langkah ini. Belum ada yang tersimpan.</p>
        <ul class="space-y-4">
            <ImportedSkill v-for="{ id, skill } in found" :key="id" :skill="skill" :skills="skills" @done="finish(id)" />
        </ul>
    </div>
    <form v-else class="space-y-3" @submit.prevent="read('text', text)">
        <div class="flex flex-wrap items-center gap-3">
            <label class="button cursor-pointer focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-teal-600">
                {{ isReading ? 'Membaca…' : 'Pilih berkas' }}<input type="file" class="sr-only" accept=".md,.zip,.skill,.txt" :disabled="isReading" @change="readFile" />
            </label>
            <p class="min-w-0 flex-1 basis-56 text-sm text-stone-600 dark:text-stone-400">SKILL.md, atau zip berisi satu atau beberapa folder skill.</p>
        </div>
        <label class="block space-y-1">
            <span class="text-sm font-medium">Atau tempel isi SKILL.md</span>
            <textarea v-model="text" class="field field-sizing-content max-h-96 min-h-32 font-mono" spellcheck="false" placeholder="---&#10;name: ringkas-rapat&#10;description: Dipakai saat saya minta notulen diringkas&#10;---&#10;1. Baca notulennya." />
        </label>
        <p v-if="problem" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ problem }}</p>
        <div class="flex justify-end gap-2">
            <button class="button button-primary" :disabled="isReading || !text.trim()">Periksa isinya</button>
            <button type="button" class="button" @click="emit('close')">Batal</button>
        </div>
    </form>
</template>
