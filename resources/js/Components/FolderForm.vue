<script setup>
import { useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import FolderPicker from './FolderPicker.vue';

const props = defineProps({
    folder: { type: Object, default: null },
    /** Tujuan folder baru. Folder yang diminta model didaftarkan lewat permintaannya. */
    url: { type: String, default: '/settings/folders' },
});

const emit = defineEmits(['saved', 'cancel']);

const form = useForm({
    name: props.folder?.name ?? '',
    path: props.folder?.path ?? '',
    can_write: props.folder?.can_write ?? null,
    local_only: props.folder?.local_only ?? null,
});

const isPicking = ref(props.folder === null);

function pick(path) {
    // Nama yang sudah diketik pengguna tidak ditimpa.
    if (form.name === '' || form.name === nameOf(form.path)) {
        form.name = nameOf(path);
    }

    form.path = path;
    isPicking.value = false;
}

function nameOf(path) {
    return path.split('\\').filter(Boolean).at(-1)?.replace(':', '') ?? '';
}

function save() {
    const options = { preserveScroll: true, onSuccess: () => emit('saved') };

    if (props.folder) {
        form.patch(`/settings/folders/${props.folder.id}`, options);
    } else {
        form.post(props.url, options);
    }
}
</script>

<template>
    <form class="space-y-4 text-sm" @submit.prevent="save">
        <div class="space-y-1">
            <p class="font-medium">Folder</p>
            <div class="flex flex-wrap items-center gap-3">
                <p class="min-w-0 break-all" :class="{ 'text-stone-500': !form.path }">{{ form.path || 'Belum dipilih' }}</p>
                <button type="button" class="button" @click="isPicking = true">{{ form.path ? 'Ganti' : 'Pilih folder' }}</button>
            </div>
            <p v-if="form.errors.path" class="text-red-700 dark:text-red-400">{{ form.errors.path }}</p>
        </div>

        <label class="block space-y-1">
            <span class="font-medium">Nama untuk dipakai di obrolan</span>
            <input v-model="form.name" class="field" maxlength="60" />
            <span v-if="form.errors.name" class="text-red-700 dark:text-red-400">{{ form.errors.name }}</span>
        </label>

        <fieldset class="space-y-1.5">
            <legend class="mb-1 font-medium">Siapa yang boleh memakai</legend>
            <label class="flex items-start gap-2">
                <input v-model="form.local_only" type="radio" :value="true" name="local_only" class="mt-1" />
                <span>Hanya model lokal<span class="block text-stone-500">Nama dan isinya tidak pernah dikirim keluar dari PC ini.</span></span>
            </label>
            <label class="flex items-start gap-2">
                <input v-model="form.local_only" type="radio" :value="false" name="local_only" class="mt-1" />
                <span>Semua model<span class="block text-stone-500">Isi yang dibaca ikut terkirim ke penyedia model yang Anda pilih.</span></span>
            </label>
            <p v-if="form.errors.local_only" class="text-red-700 dark:text-red-400">{{ form.errors.local_only }}</p>
        </fieldset>

        <fieldset class="space-y-1.5">
            <legend class="mb-1 font-medium">Isi folder</legend>
            <label class="flex items-center gap-2"><input v-model="form.can_write" type="radio" :value="false" name="can_write" />Hanya dibaca</label>
            <label class="flex items-start gap-2">
                <input v-model="form.can_write" type="radio" :value="true" name="can_write" class="mt-1" />
                <span>Boleh diubah<span class="block text-stone-500">Setiap perubahan tetap menunggu persetujuan Anda.</span></span>
            </label>
            <p v-if="form.errors.can_write" class="text-red-700 dark:text-red-400">{{ form.errors.can_write }}</p>
        </fieldset>

        <div class="flex gap-2">
            <button class="button button-primary" :disabled="form.processing">{{ folder ? 'Simpan' : 'Tambah folder' }}</button>
            <button type="button" class="button" @click="$emit('cancel')">Batal</button>
        </div>

        <FolderPicker v-if="isPicking" :start="form.path" @pick="pick" @close="isPicking = false" />
    </form>
</template>
