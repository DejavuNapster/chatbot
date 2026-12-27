<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { matches } from '../lib/search';
import { toServerForm, toServerInput } from '../lib/tools';
import LoadingModal from './LoadingModal.vue';
import RevealedText from './RevealedText.vue';
import ToolServerForm from './ToolServerForm.vue';

const props = defineProps({ server: { type: Object, required: true } });

const url = `/tools/${props.server.id}`;
const keepPlace = { preserveScroll: true, preserveState: true };

const form = useForm(toServerForm());
const mode = ref('view');
const isConnecting = ref(false);
const search = ref('');

const isProgram = computed(() => props.server.transport === 'program');
const tools = computed(() => props.server.tools.filter(({ name, title, description }) => matches(search.value, name, title ?? '', description)));
const storedValues = computed(() => (isProgram.value ? props.server.env : props.server.headers).map(({ name }) => name).join(', '));

const state = computed(() => {
    if (!props.server.is_active) {
        return 'Dimatikan';
    }

    return props.server.is_connected ? `${props.server.tools.filter(({ is_active: isActive }) => isActive).length} dari ${props.server.tools.length} alat dipakai` : 'Belum dijalankan';
});

function startEditing() {
    form.clearErrors();
    Object.assign(form, toServerForm(props.server));
    mode.value = 'edit';
}

function save() {
    form.transform(toServerInput).patch(url, { ...keepPlace, onSuccess: () => (mode.value = 'view') });
}

function connect() {
    isConnecting.value = true;
    router.post(`${url}/connect`, {}, { ...keepPlace, showProgress: false, onFinish: () => (isConnecting.value = false) });
}

function change(changes) {
    router.patch(url, changes, keepPlace);
}

function changeTool({ id }, field, { target }) {
    router.patch(
        `/server-tools/${id}`,
        { [field]: target.checked },
        // Perubahannya bisa ditolak, misalnya karena batas jumlah alat. Vue tidak mengembalikan centangnya sendiri.
        { ...keepPlace, onFinish: () => (target.checked = props.server.tools.find((tool) => tool.id === id)?.[field] ?? false) },
    );
}
</script>

<template>
    <section class="panel-card" :aria-label="server.name">
        <ToolServerForm v-if="mode === 'edit'" :form="form" :server="server" @submit="save" @cancel="mode = 'view'" />

        <template v-else>
            <header class="flex flex-wrap items-center gap-2">
                <div class="min-w-0 flex-1 basis-48">
                    <h2 class="font-semibold break-words"><RevealedText :text="server.name" /></h2>
                    <p class="text-sm text-stone-500 dark:text-stone-400">{{ state }}</p>
                </div>
                <template v-if="mode === 'delete'">
                    <span class="text-sm">Hapus server ini?</span>
                    <button type="button" class="button text-red-700 dark:text-red-400" @click="router.delete(url, { preserveScroll: true })">Ya, hapus</button>
                    <button type="button" class="button" @click="mode = 'view'">Batal</button>
                </template>
                <template v-else>
                    <button v-if="server.is_connected" type="button" class="button" @click="connect">Ambil ulang</button>
                    <button type="button" class="button" @click="startEditing">Ubah</button>
                    <button type="button" class="button" @click="mode = 'delete'">Hapus</button>
                </template>
            </header>

            <!-- Selalu tampil utuh, supaya tidak ada bagian perintah yang terlewat. -->
            <pre class="rounded-lg bg-stone-100 px-3 py-2 font-mono text-xs dark:bg-stone-800"><RevealedText :text="isProgram ? server.command_line : server.url" /></pre>
            <p v-if="server.folder || storedValues" class="space-x-3 text-sm break-words text-stone-500 dark:text-stone-400">
                <span v-if="server.folder">Folder: <RevealedText :text="server.folder" /></span>
                <span v-if="storedValues">{{ isProgram ? 'Variabel' : 'Header' }}: <RevealedText :text="storedValues" /></span>
            </p>

            <p v-if="server.problem" class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm break-words text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert"><RevealedText :text="server.problem" /></p>

            <div v-if="!server.is_connected" class="space-y-3 rounded-lg border border-amber-300 bg-amber-50 p-3 text-sm text-amber-950 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-100">
                <template v-if="server.placeholders.length">
                    <p>Isi dulu lewat <strong>Ubah</strong>: <code class="font-mono break-words">{{ server.placeholders.join(', ') }}</code></p>
                </template>
                <template v-else>
                    <p v-if="isProgram">Program ini berjalan dengan hak Windows Anda, jadi bisa membaca dan mengubah file Anda. Jalankan hanya kalau Anda percaya pembuatnya.</p>
                    <p v-else>Server ini menerima semua isian yang ditulis model untuk alatnya. Sambungkan hanya kalau Anda percaya pemiliknya.</p>
                    <button type="button" class="button button-primary" @click="connect">{{ isProgram ? 'Jalankan dan ambil alatnya' : 'Sambungkan dan ambil alatnya' }}</button>
                </template>
            </div>

            <template v-if="server.is_connected">
                <input v-if="server.tools.length > 10" v-model="search" type="search" class="field" placeholder="Cari alat…" :aria-label="`Cari alat ${server.name}`" />
                <div v-if="server.tools.length" class="relative max-h-112 overflow-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="sticky top-0 bg-white text-stone-500 dark:bg-stone-900 dark:text-stone-400">
                            <tr>
                                <th class="py-1 pr-3 font-medium">Alat</th>
                                <th class="w-16 px-2 py-1 text-center font-medium">Dipakai</th>
                                <th class="w-20 px-2 py-1 text-center font-medium">Langsung jalan</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="tool in tools" :key="tool.id" class="border-t border-stone-100 align-top dark:border-stone-800">
                                <td class="py-2 pr-3 [overflow-wrap:anywhere]">
                                    <p class="font-medium"><RevealedText :text="tool.title ?? tool.name" /></p>
                                    <p class="line-clamp-2 text-stone-500 dark:text-stone-400" :title="tool.description"><RevealedText :text="tool.description" /></p>
                                    <p v-if="tool.hints.length" class="text-stone-500 dark:text-stone-400">Menurut server: {{ tool.hints.join(', ') }}</p>
                                </td>
                                <td class="px-2 py-2.5 text-center">
                                    <input type="checkbox" :checked="tool.is_active" :aria-label="`Pakai ${tool.name}`" @change="changeTool(tool, 'is_active', $event)" />
                                </td>
                                <td class="px-2 py-2.5 text-center">
                                    <input
                                        type="checkbox"
                                        :checked="tool.runs_directly"
                                        :disabled="!tool.is_active"
                                        :aria-label="`${tool.name} langsung jalan`"
                                        @change="changeTool(tool, 'runs_directly', $event)"
                                    />
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <p v-else class="text-sm text-stone-500 dark:text-stone-400">Server ini tidak punya alat.</p>
            </template>

            <div class="flex flex-wrap gap-x-5 gap-y-2 text-sm">
                <label class="flex items-center gap-2"><input type="checkbox" :checked="server.is_active" @change="change({ is_active: $event.target.checked })" />Menyala</label>
                <label class="flex items-center gap-2"><input type="checkbox" :checked="server.local_only" @change="change({ local_only: $event.target.checked })" />Hanya model lokal</label>
            </div>
        </template>

        <LoadingModal
            v-if="isConnecting"
            :title="isProgram ? `Menjalankan ${server.name}` : `Menyambungkan ${server.name}`"
            detail="Mengambil daftar alatnya."
            :slow-detail="isProgram ? 'Pertama kali bisa lama, karena programnya mungkin diunduh dulu. Kalau tidak ada jawaban, prosesnya berhenti sendiri.' : 'Servernya lambat menjawab. Kalau tidak ada jawaban, prosesnya berhenti sendiri.'"
        />
    </section>
</template>
