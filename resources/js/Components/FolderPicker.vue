<script setup>
import { onMounted, ref, useTemplateRef } from 'vue';
import { get } from '../lib/http';

const props = defineProps({
    start: { type: String, default: '' },
});

const emit = defineEmits(['pick', 'close']);

const dialog = useTemplateRef('dialog');
const current = ref({ path: '', parent: null, folders: [] });
const problem = ref('');
const isLoading = ref(false);

async function open(path) {
    isLoading.value = true;
    problem.value = '';

    try {
        current.value = await get(`/settings/folders/browse?path=${encodeURIComponent(path)}`);
    } catch (error) {
        problem.value = error.message;
    } finally {
        isLoading.value = false;
    }
}

function pick() {
    emit('pick', current.value.path);
}

onMounted(() => {
    dialog.value.showModal();
    open(props.start);
});
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto w-[calc(100%-2rem)] max-w-lg rounded-2xl border border-stone-200 bg-white p-0 text-stone-900 shadow-xl backdrop:bg-stone-950/60 dark:border-stone-800 dark:bg-stone-900 dark:text-stone-100"
        aria-labelledby="judul-pemilih-folder"
        @close="$emit('close')"
    >
        <div class="flex max-h-[80vh] flex-col">
            <header class="space-y-2 border-b border-stone-200 p-4 dark:border-stone-800">
                <h2 id="judul-pemilih-folder" class="font-semibold">Pilih folder</h2>
                <p class="text-sm break-all text-stone-600 dark:text-stone-400">{{ current.path || 'Folder umum dan drive di PC ini' }}</p>
                <button v-if="current.parent !== null" type="button" class="button" @click="open(current.parent)">↑ Naik satu tingkat</button>
            </header>

            <p v-if="problem" class="p-4 text-sm text-red-700 dark:text-red-400" role="alert">{{ problem }}</p>
            <p v-else-if="!isLoading && current.folders.length === 0" class="p-4 text-sm text-stone-500">Tidak ada folder lain di dalamnya.</p>
            <ul class="min-h-40 flex-1 overflow-y-auto p-2" :aria-busy="isLoading">
                <li v-for="folder in current.folders" :key="folder.path">
                    <button type="button" class="w-full truncate rounded-lg px-3 py-2 text-left text-sm hover:bg-stone-100 focus-visible:outline-2 focus-visible:outline-teal-600 dark:hover:bg-stone-800" @click="open(folder.path)">
                        {{ folder.name }}
                    </button>
                </li>
            </ul>

            <footer class="flex flex-wrap gap-2 border-t border-stone-200 p-4 dark:border-stone-800">
                <button type="button" class="button button-primary" :disabled="!current.path || isLoading" @click="pick">Pakai folder ini</button>
                <button type="button" class="button" @click="$emit('close')">Batal</button>
            </footer>
        </div>
    </dialog>
</template>
