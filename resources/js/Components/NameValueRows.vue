<script setup>
import { isSample } from '../lib/tools';

defineProps({
    label: { type: String, required: true },
    addLabel: { type: String, required: true },
    /** Nama yang nilainya sudah tersimpan. Nilainya tidak pernah dikirim ke halaman ini. */
    stored: { type: Array, default: () => [] },
    placeholder: { type: String, default: 'Nilai' },
    errors: { type: Object, required: true },
    field: { type: String, required: true },
});

const rows = defineModel({ type: Array, required: true });

const add = () => (rows.value = [...rows.value, { name: '', value: '' }]);
const remove = (index) => (rows.value = rows.value.filter((_, position) => position !== index));
</script>

<template>
    <fieldset class="space-y-2">
        <legend class="text-sm font-medium">{{ label }}</legend>
        <div v-for="(row, index) in rows" :key="index" class="space-y-1">
            <div class="flex flex-wrap gap-2">
                <input v-model="row.name" class="field flex-1 basis-32 font-mono" placeholder="Nama" :aria-label="`${label}: nama ke-${index + 1}`" spellcheck="false" />
                <input
                    v-model="row.value"
                    class="field flex-2 basis-40 font-mono"
                    :type="isSample(row.value) ? 'text' : 'password'"
                    autocomplete="new-password"
                    :placeholder="stored.includes(row.name) ? 'Tersimpan. Kosongkan kalau tidak diubah.' : placeholder"
                    :aria-label="`${label}: nilai ${row.name || index + 1}`"
                />
                <button type="button" class="button" :aria-label="`Hapus ${row.name || 'baris ini'}`" @click="remove(index)">×</button>
            </div>
            <p v-for="key in ['name', 'value']" :key="key" class="text-sm text-red-700 empty:hidden dark:text-red-400">{{ errors[`${field}.${index}.${key}`] }}</p>
        </div>
        <button type="button" class="button" @click="add">{{ addLabel }}</button>
    </fieldset>
</template>
