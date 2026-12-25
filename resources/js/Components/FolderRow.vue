<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import FolderForm from './FolderForm.vue';

const props = defineProps({
    folder: { type: Object, required: true },
});

const mode = ref('view');

function destroy() {
    router.delete(`/settings/folders/${props.folder.id}`, { preserveScroll: true });
}
</script>

<template>
    <li class="space-y-3 px-5 py-4">
        <FolderForm v-if="mode === 'edit'" :folder="folder" @saved="mode = 'view'" @cancel="mode = 'view'" />
        <div v-else class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <div class="min-w-0 flex-1 basis-64">
                <p class="font-medium">{{ folder.name }}</p>
                <p class="text-sm break-all text-stone-500 dark:text-stone-400">{{ folder.path }}</p>
                <p class="text-sm">
                    {{ folder.local_only ? 'Hanya model lokal' : 'Semua model' }} · {{ folder.can_write ? 'Boleh diubah' : 'Hanya dibaca' }}
                    <span v-if="!folder.exists" class="text-red-700 dark:text-red-400">· tidak ditemukan</span>
                </p>
            </div>
            <div v-if="mode === 'delete'" class="flex flex-wrap items-center gap-2 text-sm">
                <span>Cabut akses ke folder ini?</span>
                <button type="button" class="button text-red-700 dark:text-red-400" @click="destroy">Ya, cabut</button>
                <button type="button" class="button" @click="mode = 'view'">Batal</button>
            </div>
            <div v-else class="flex gap-2">
                <button type="button" class="button" @click="mode = 'edit'">Ubah</button>
                <button type="button" class="button" @click="mode = 'delete'">Cabut</button>
            </div>
        </div>
    </li>
</template>
