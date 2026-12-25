<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import FolderForm from './FolderForm.vue';
import FolderRow from './FolderRow.vue';

defineProps({
    folders: { type: Array, required: true },
    pcAccess: { type: String, required: true },
    commandAccess: { type: String, required: true },
});

const isAdding = ref(false);

function setAccess(name, event) {
    router.put(`/settings/${name}`, { access: event.target.value }, { preserveScroll: true });
}
</script>

<template>
    <section class="space-y-4" aria-labelledby="judul-akses-pc">
        <header class="flex flex-wrap items-center gap-3">
            <div class="min-w-0 flex-1 basis-64">
                <h2 id="judul-akses-pc" class="text-lg font-semibold">Folder dan PC</h2>
                <p class="text-sm text-stone-500">Model hanya bisa memakai folder yang ada di daftar ini.</p>
            </div>
            <button v-if="!isAdding" type="button" class="button" @click="isAdding = true">Tambah folder</button>
        </header>

        <div class="divide-y divide-stone-200 rounded-xl border border-stone-200 bg-white dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
            <div v-if="isAdding" class="p-5">
                <FolderForm @saved="isAdding = false" @cancel="isAdding = false" />
            </div>
            <ul v-if="folders.length" class="divide-y divide-stone-200 dark:divide-stone-800">
                <FolderRow v-for="folder in folders" :key="folder.id" :folder="folder" />
            </ul>
            <p v-else-if="!isAdding" class="px-5 py-4 text-sm text-stone-500">Belum ada folder.</p>

            <label class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4">
                <span class="min-w-0 flex-1 basis-64">
                    <span class="font-medium">Kondisi PC</span>
                    <span class="block text-sm text-stone-500">Isi disk, memori, prosesor, kartu grafis, dan nama program yang berjalan.</span>
                </span>
                <select class="field w-auto" :value="pcAccess" @change="setAccess('pc-access', $event)">
                    <option value="local">Hanya model lokal</option>
                    <option value="all">Semua model</option>
                    <option value="off">Mati</option>
                </select>
            </label>
            <label class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4">
                <span class="min-w-0 flex-1 basis-64">
                    <span class="font-medium">Perintah PowerShell</span>
                    <span class="block text-sm text-stone-500">Model boleh mengajukan perintah untuk PC ini. Setiap perintah tetap menunggu persetujuan Anda, dan tidak dibatasi oleh daftar folder di atas.</span>
                </span>
                <select class="field w-auto" :value="commandAccess" @change="setAccess('command-access', $event)">
                    <option value="local">Hanya model lokal</option>
                    <option value="all">Semua model</option>
                    <option value="off">Mati</option>
                </select>
            </label>
        </div>
    </section>
</template>
