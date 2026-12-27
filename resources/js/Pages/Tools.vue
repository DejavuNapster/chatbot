<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PanelLayout from '../Components/PanelLayout.vue';
import ToolServerCard from '../Components/ToolServerCard.vue';
import ToolServerForm from '../Components/ToolServerForm.vue';
import { toServerForm, toServerInput } from '../lib/tools';

const props = defineProps({
    servers: { type: Array, required: true },
    limit: { type: Number, required: true },
});

const EXAMPLE = `{
  "mcpServers": {
    "nama": { "command": "npx", "args": ["-y", "nama-paket-server"] }
  }
}`;

/** Yang sedang ditambahkan: '', 'manual', atau 'import'. */
const adding = ref('');
const form = useForm(toServerForm());
const imported = useForm({ json: '' });

const activeCount = computed(() => props.servers.flatMap(({ tools }) => tools).filter(({ is_active: isActive }) => isActive).length);

function finish(finished) {
    finished.reset();
    adding.value = '';
}

function add() {
    form.transform(toServerInput).post('/tools', { preserveScroll: true, onSuccess: () => finish(form) });
}

function importJson() {
    imported.post('/tools/import', { preserveScroll: true, onSuccess: () => finish(imported) });
}

async function readFile(event) {
    imported.json = (await event.target.files[0]?.text()) ?? imported.json;
    event.target.value = '';
}
</script>

<template>
    <PanelLayout title="Alat" description="Sambungkan server MCP supaya model bisa memakai layanan dan program lain.">
        <div class="space-y-2 text-sm text-stone-600 dark:text-stone-400">
            <p>Setiap pemakaian alat menunggu persetujuan Anda di obrolan. Centang <strong>Langsung jalan</strong> hanya untuk alat yang Anda percaya, misalnya yang cuma membaca.</p>
            <p>Key yang Anda isi disimpan terenkripsi dan hanya diberikan ke server itu, bukan ke model.</p>
        </div>

        <div class="panel-card">
            <ToolServerForm v-if="adding === 'manual'" :form="form" @submit="add" @cancel="adding = ''" />
            <form v-else-if="adding === 'import'" class="space-y-3" @submit.prevent="importJson">
                <label class="block space-y-1">
                    <span class="text-sm font-medium">JSON dari petunjuk servernya, atau dari Claude, VS Code, dan Cursor</span>
                    <textarea v-model="imported.json" class="field field-sizing-content max-h-96 min-h-40 font-mono" :placeholder="EXAMPLE" spellcheck="false" />
                    <span v-if="imported.errors.json" class="block text-sm text-red-700 dark:text-red-400" role="alert">{{ imported.errors.json }}</span>
                </label>
                <div class="flex flex-wrap items-center gap-2">
                    <label class="button cursor-pointer focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-teal-600">
                        Pilih berkas<input type="file" class="sr-only" accept=".json,application/json" @change="readFile" />
                    </label>
                    <p class="min-w-0 flex-1 basis-48 text-sm text-stone-500 dark:text-stone-400">Mengimpor tidak menjalankan apa pun.</p>
                    <button class="button button-primary" :disabled="imported.processing">Impor</button>
                    <button type="button" class="button" @click="adding = ''">Batal</button>
                </div>
            </form>
            <div v-else class="flex flex-wrap items-center gap-2">
                <button type="button" class="button button-primary" @click="adding = 'manual'">Tulis sendiri</button>
                <button type="button" class="button" @click="adding = 'import'">Impor JSON</button>
                <p class="ml-auto text-sm text-stone-500 dark:text-stone-400">{{ activeCount }} dari {{ limit }} alat dipakai</p>
            </div>
        </div>

        <ToolServerCard v-for="server in servers" :key="server.id" :server="server" />
        <p v-if="!servers.length" class="py-10 text-center text-stone-500">Belum ada server.</p>
    </PanelLayout>
</template>
