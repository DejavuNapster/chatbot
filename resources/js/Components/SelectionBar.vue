<script setup>
defineProps({
    selection: { type: Object, required: true },
    noun: { type: String, required: true },
    warning: { type: String, required: true },
});

const emit = defineEmits(['confirm', 'cancel']);
</script>

<template>
    <div class="flex min-h-13 flex-wrap items-center gap-x-3 gap-y-2 px-4 py-2 text-sm">
        <label class="flex flex-1 items-center gap-3">
            <input type="checkbox" :checked="selection.areAllChosen" @change="selection.toggleAll" />
            {{ selection.chosen.length ? `${selection.chosen.length} dipilih` : 'Pilih semua di halaman ini' }}
        </label>
        <template v-if="selection.isConfirming">
            <span role="alert">Hapus {{ selection.chosen.length }} {{ noun }}? {{ warning }}</span>
            <button type="button" class="button text-red-700 dark:text-red-400" :disabled="selection.isDeleting" @click="selection.destroy">Ya, hapus</button>
            <button type="button" class="button" @click="emit('cancel')">Batal</button>
        </template>
        <button v-else-if="selection.chosen.length" type="button" class="button" @click="emit('confirm')">Hapus</button>
    </div>
</template>
