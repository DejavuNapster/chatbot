<script setup>
defineProps({
    /** Formulir Inertia dengan name, when_to_use, steps, dan local_only. */
    form: { type: Object, required: true },
    submitLabel: { type: String, default: 'Simpan' },
    canCancel: { type: Boolean, default: false },
    cancelLabel: { type: String, default: 'Batal' },
});

defineEmits(['submit', 'cancel']);
</script>

<template>
    <form class="space-y-3" @submit.prevent="$emit('submit')">
        <label class="block space-y-1">
            <span class="text-sm font-medium">Nama</span>
            <input v-model="form.name" class="field" required placeholder="Rapikan Unduhan" />
            <span v-if="form.errors.name" class="block text-sm text-red-700 dark:text-red-400" role="alert">{{ form.errors.name }}</span>
        </label>
        <label class="block space-y-1">
            <span class="text-sm font-medium">Kapan dipakai</span>
            <!-- Memanjang sendiri, karena penjelasan skill impor bisa beberapa baris dan harus terbaca utuh. -->
            <textarea v-model="form.when_to_use" class="field field-sizing-content" rows="1" required placeholder="Saat saya minta folder Unduhan dirapikan" />
            <span v-if="form.errors.when_to_use" class="block text-sm text-red-700 dark:text-red-400" role="alert">{{ form.errors.when_to_use }}</span>
        </label>
        <label class="block space-y-1">
            <span class="text-sm font-medium">Langkah</span>
            <textarea v-model="form.steps" class="field field-sizing-content min-h-32" required placeholder="1. Lihat isi folder Unduhan.&#10;2. Kelompokkan ke subfolder Gambar, Dokumen, dan Arsip." />
            <span v-if="form.errors.steps" class="block text-sm text-red-700 dark:text-red-400" role="alert">{{ form.errors.steps }}</span>
        </label>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
            <label class="flex flex-1 basis-48 items-center gap-2 text-sm">
                <input v-model="form.local_only" type="checkbox" />
                Hanya model lokal
            </label>
            <button class="button button-primary" :disabled="form.processing">{{ submitLabel }}</button>
            <button v-if="canCancel" type="button" class="button" @click="$emit('cancel')">{{ cancelLabel }}</button>
        </div>
    </form>
</template>
