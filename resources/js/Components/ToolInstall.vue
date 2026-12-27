<script setup>
import { ref, watch } from 'vue';
import { post, RequestFailed } from '../lib/http';
import RevealedText from './RevealedText.vue';
import ServerInstall from './ServerInstall.vue';

const props = defineProps({
    /** JSON yang ditemukan di kolom pesan. Kosong kalau kartunya dibuka dari tombol +. */
    json: { type: String, default: '' },
});

const emit = defineEmits(['installed', 'close']);

const EXAMPLE = `{
  "mcpServers": {
    "nama": { "command": "npx", "args": ["-y", "nama-paket-server"] }
  }
}`;

const text = ref('');
const servers = ref([]);
const problem = ref('');
const isWriting = ref(false);

async function read(json) {
    problem.value = '';

    try {
        const found = (await (await post('/tools/preview', { json })).json()).servers;

        // Isi pesannya bisa berubah lagi selagi yang ini diperiksa.
        if (json === (props.json || text.value)) {
            servers.value = found.map((server, id) => ({ ...server, id: `${json}-${id}` }));
        }
    } catch (error) {
        problem.value = error instanceof RequestFailed ? error.message : 'JSON-nya gagal diperiksa. Coba lagi.';
    }
}

function finish(id, installed = null) {
    if (installed) {
        emit('installed', installed);
    }

    servers.value = servers.value.filter((server) => server.id !== id);

    if (!servers.value.some((server) => server.problem === null)) {
        emit('close');
    }
}

watch(() => props.json, (json) => json && read(json), { immediate: true });
</script>

<template>
    <ServerInstall v-if="isWriting" @installed="(emit('installed', $event), emit('close'))" @skipped="isWriting = false" />
    <ul v-else-if="servers.length" class="space-y-5">
        <li v-for="server in servers" :key="server.id">
            <p v-if="server.problem" class="text-sm text-red-700 dark:text-red-400"><RevealedText :text="server.name" />: {{ server.problem }}</p>
            <ServerInstall v-else :server="server" :can-skip="!json || servers.length > 1" @installed="finish(server.id, $event)" @skipped="finish(server.id)" />
        </li>
    </ul>
    <p v-else-if="json" class="text-sm" :class="problem ? 'text-red-700 dark:text-red-400' : 'animate-pulse text-stone-600 dark:text-stone-400'" role="status">{{ problem || 'Memeriksa isinya…' }}</p>
    <form v-else class="space-y-3" @submit.prevent="read(text)">
        <label class="block space-y-1">
            <span class="text-sm font-medium">JSON dari petunjuk servernya</span>
            <textarea v-model="text" class="field field-sizing-content max-h-80 min-h-32 font-mono" :placeholder="EXAMPLE" spellcheck="false" />
        </label>
        <p v-if="problem" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ problem }}</p>
        <div class="flex flex-wrap items-center gap-2">
            <button class="button button-primary" :disabled="!text.trim()">Periksa isinya</button>
            <button type="button" class="button" @click="isWriting = true">Isi formulir</button>
            <button type="button" class="button" @click="emit('close')">Batal</button>
        </div>
    </form>
</template>
