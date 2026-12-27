<script setup>
import NameValueRows from './NameValueRows.vue';

const props = defineProps({
    /** Formulir Inertia dengan isi dari toServerForm. */
    form: { type: Object, required: true },
    server: { type: Object, default: null },
    submitLabel: { type: String, default: 'Simpan' },
    note: { type: String, default: 'Menyimpan tidak menjalankan apa pun.' },
});

defineEmits(['submit', 'cancel']);

const storedNames = (rows) => (rows ?? []).filter(({ value }) => value === null).map(({ name }) => name);
const stored = { env: storedNames(props.server?.env), headers: storedNames(props.server?.headers) };
</script>

<template>
    <form class="space-y-4" @submit.prevent="$emit('submit')">
        <label class="block space-y-1">
            <span class="text-sm font-medium">Nama</span>
            <input v-model="form.name" class="field" required placeholder="GitHub" />
            <span v-if="form.errors.name" class="block text-sm text-red-700 dark:text-red-400" role="alert">{{ form.errors.name }}</span>
        </label>

        <fieldset class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
            <legend class="mb-1 font-medium">Jenis server</legend>
            <label class="flex items-center gap-2"><input v-model="form.transport" type="radio" value="program" />Program di PC ini</label>
            <label class="flex items-center gap-2"><input v-model="form.transport" type="radio" value="web" />Alamat web</label>
        </fieldset>

        <template v-if="form.transport === 'program'">
            <label class="block space-y-1">
                <span class="text-sm font-medium">Program</span>
                <input v-model="form.command" class="field font-mono" required placeholder="npx" spellcheck="false" />
                <span v-if="form.errors.command" class="block text-sm text-red-700 dark:text-red-400" role="alert">{{ form.errors.command }}</span>
            </label>
            <label class="block space-y-1">
                <span class="text-sm font-medium">Argumen, satu di setiap baris</span>
                <textarea v-model="form.args" class="field field-sizing-content min-h-20 font-mono" placeholder="-y&#10;nama-paket-server" spellcheck="false" />
                <span v-if="form.errors.args" class="block text-sm text-red-700 dark:text-red-400" role="alert">{{ form.errors.args }}</span>
            </label>
            <label class="block space-y-1">
                <span class="text-sm font-medium">Folder kerja (opsional)</span>
                <input v-model="form.folder" class="field font-mono" placeholder="D:\Proyek" spellcheck="false" />
                <span v-if="form.errors.folder" class="block text-sm text-red-700 dark:text-red-400" role="alert">{{ form.errors.folder }}</span>
            </label>
            <NameValueRows v-model="form.env" label="Variabel, misalnya key" add-label="Tambah variabel" field="env" :stored="stored.env" :errors="form.errors" />
        </template>
        <template v-else>
            <label class="block space-y-1">
                <span class="text-sm font-medium">Alamat</span>
                <input v-model="form.url" class="field font-mono" required placeholder="https://contoh.com/mcp" spellcheck="false" />
                <span v-if="form.errors.url" class="block text-sm text-red-700 dark:text-red-400" role="alert">{{ form.errors.url }}</span>
            </label>
            <NameValueRows v-model="form.headers" label="Header, misalnya Authorization" add-label="Tambah header" field="headers" :stored="stored.headers" :errors="form.errors" />
        </template>

        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <label class="flex flex-1 basis-48 items-center gap-2 text-sm"><input v-model="form.local_only" type="checkbox" />Hanya model lokal</label>
            <button class="button button-primary" :disabled="form.processing">{{ submitLabel }}</button>
            <button type="button" class="button" @click="$emit('cancel')">Batal</button>
        </div>
        <p class="text-sm text-stone-500 dark:text-stone-400">{{ note }}</p>
    </form>
</template>
