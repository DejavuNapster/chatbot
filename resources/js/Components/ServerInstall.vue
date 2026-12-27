<script setup>
import { computed, nextTick, reactive, ref, useTemplateRef } from 'vue';
import { post, RequestFailed } from '../lib/http';
import { commandLine, isSample, toServerForm, toServerInput } from '../lib/tools';
import LoadingModal from './LoadingModal.vue';
import NameValueRows from './NameValueRows.vue';
import RevealedText from './RevealedText.vue';
import ToolServerForm from './ToolServerForm.vue';

const props = defineProps({
    /** Isian dari JSON, atau null untuk ditulis sendiri. */
    server: { type: Object, default: null },
    canSkip: { type: Boolean, default: false },
});

const emit = defineEmits(['installed', 'skipped']);

const form = reactive({ ...toServerForm(props.server ?? {}), errors: {}, processing: false });
// Nilai contoh dikosongkan supaya jelas masih harus diisi.
for (const rows of [form.env, form.headers]) {
    rows.filter(({ value }) => isSample(value) && !value.includes(' ')).forEach((row) => (row.value = ''));
}

const isEditing = ref(props.server === null);
const problem = ref('');
const alert = useTemplateRef('alert');

const input = computed(() => {
    const { errors, processing, ...fields } = form;

    return toServerInput(fields);
});
const isProgram = computed(() => form.transport === 'program');
const values = computed(() => (isProgram.value ? 'env' : 'headers'));

/** Isian contoh di luar baris nilainya hanya bisa diganti lewat formulir lengkap. */
const templates = computed(() => (isProgram.value ? [form.command, ...input.value.args, form.folder] : [form.url]).filter(isSample));
const unfilled = computed(() => form[values.value].filter(({ name, value }) => name.trim() && (value.trim() === '' || isSample(value))).map(({ name }) => name));

/** Isian yang hanya terlihat di formulir lengkap. */
const HIDDEN = /^(?:transport|command|args|folder|url)\b/;

async function install() {
    form.processing = true;
    form.errors = {};
    problem.value = '';

    try {
        emit('installed', await (await post('/tools/install', input.value)).json());
    } catch (error) {
        const errors = error instanceof RequestFailed ? error.errors : {};
        const { server, ...fields } = errors;

        form.errors = fields;
        problem.value = server ?? (Object.keys(fields).length ? '' : error instanceof RequestFailed ? error.message : 'Server gagal dipasang. Coba lagi.');
        isEditing.value ||= Object.keys(fields).some((field) => HIDDEN.test(field));
    } finally {
        form.processing = false;
        await nextTick();
        alert.value?.scrollIntoView({ block: 'nearest' });
    }
}
</script>

<template>
    <div class="space-y-3 text-sm">
        <ToolServerForm v-if="isEditing" :form="form" submit-label="Lanjut" note="Perintah lengkapnya ditampilkan sekali lagi sebelum dijalankan." @submit="isEditing = false" @cancel="server ? (isEditing = false) : emit('skipped')" />
        <form v-else class="space-y-3" @submit.prevent="install">
            <label class="block space-y-1">
                <span class="font-medium">Nama</span>
                <input v-model="form.name" class="field" required maxlength="40" />
                <span v-if="form.errors.name" class="block text-red-700 dark:text-red-400" role="alert">{{ form.errors.name }}</span>
            </label>

            <div class="space-y-1">
                <p class="font-medium">{{ isProgram ? 'Yang akan dijalankan' : 'Yang akan dihubungi' }}</p>
                <!-- Selalu tampil utuh, supaya tidak ada bagian perintah yang terlewat. -->
                <pre class="rounded-lg bg-stone-100 px-3 py-2 font-mono text-xs dark:bg-stone-800"><RevealedText :text="isProgram ? commandLine(form.command, input.args) : form.url" /></pre>
                <p v-if="isProgram && form.folder" class="break-words text-stone-500 dark:text-stone-400">Folder: <RevealedText :text="form.folder" /></p>
            </div>

            <NameValueRows v-if="form[values].length" v-model="form[values]" :label="isProgram ? 'Variabel' : 'Header'" :add-label="isProgram ? 'Tambah variabel' : 'Tambah header'" :field="values" placeholder="Wajib diisi" :errors="form.errors" />

            <p v-if="templates.length" class="text-amber-800 dark:text-amber-400">Masih ada isian contoh. Ganti dulu lewat <strong>Ubah</strong>: <code class="font-mono break-words">{{ templates.join(', ') }}</code></p>
            <p v-if="unfilled.length" class="text-amber-800 dark:text-amber-400">Isi dulu nilai <span class="font-mono break-words">{{ unfilled.join(', ') }}</span>, atau hapus barisnya kalau tidak dipakai.</p>
            <p class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-amber-950 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100">
                {{
                    isProgram
                        ? 'Program ini berjalan dengan hak Windows Anda, jadi bisa membaca dan mengubah file Anda. Pasang hanya kalau Anda percaya pembuatnya.'
                        : 'Server ini menerima semua isian yang ditulis model untuk alatnya. Pasang hanya kalau Anda percaya pemiliknya.'
                }}
            </p>
            <p v-if="problem" ref="alert" class="rounded-lg border border-red-300 bg-red-50 p-3 max-h-40 overflow-y-auto break-words text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert"><RevealedText :text="problem" /></p>

            <div class="flex flex-wrap items-center gap-2">
                <button class="button button-primary" :disabled="templates.length > 0 || unfilled.length > 0 || form.processing">{{ isProgram ? 'Pasang dan jalankan' : 'Pasang dan sambungkan' }}</button>
                <button type="button" class="button" @click="isEditing = true">Ubah</button>
                <button v-if="canSkip" type="button" class="button" @click="emit('skipped')">Lewati</button>
                <label class="ml-auto flex items-center gap-2"><input v-model="form.local_only" type="checkbox" />Hanya model lokal</label>
            </div>
        </form>

        <LoadingModal
            v-if="form.processing"
            :title="isProgram ? `Menjalankan ${form.name}` : `Menyambungkan ${form.name}`"
            detail="Mengambil daftar alatnya."
            :slow-detail="isProgram ? 'Pertama kali bisa lama, karena programnya mungkin diunduh dulu. Kalau tidak ada jawaban, prosesnya berhenti sendiri.' : 'Servernya lambat menjawab. Kalau tidak ada jawaban, prosesnya berhenti sendiri.'"
        />
    </div>
</template>
