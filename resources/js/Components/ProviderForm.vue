<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { isThisComputer } from '../lib/address';

const props = defineProps({
    drivers: { type: Array, required: true },
    provider: { type: Object, default: null },
});

const emit = defineEmits(['saved', 'cancel']);

const form = useForm({
    name: props.provider?.name ?? 'LM Studio',
    driver: props.provider?.driver ?? 'openai-compatible',
    url: props.provider ? (props.provider.url ?? '') : 'http://localhost:1234/v1',
    api_key: '',
    is_active: props.provider?.is_active ?? true,
    is_local: props.provider?.is_local ?? true,
});

// Penyedia yang memakai akun hanya bisa dibuat lewat panduannya.
const choices = computed(() => props.drivers.filter((option) => !option.uses_account || option.value === props.provider?.driver));
const driver = computed(() => props.drivers.find(({ value }) => value === form.driver));

function changeDriver() {
    form.url = '';
    form.is_local = false;
    form.name = driver.value.label;
}

function save() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            form.reset('api_key');
            emit('saved');
        },
    };

    if (props.provider) {
        form.patch(`/settings/providers/${props.provider.id}`, options);
    } else {
        form.post('/settings/providers', options);
    }
}
</script>

<template>
    <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="save">
        <label class="space-y-1 text-sm">
            <span class="font-medium">Jenis</span>
            <select v-model="form.driver" class="field" :disabled="provider !== null" @change="changeDriver">
                <option v-for="option in choices" :key="option.value" :value="option.value">{{ option.label }}</option>
            </select>
        </label>

        <label class="space-y-1 text-sm">
            <span class="font-medium">Nama</span>
            <input v-model="form.name" class="field" />
            <span v-if="form.errors.name" class="text-red-700 dark:text-red-400">{{ form.errors.name }}</span>
        </label>

        <label v-if="!driver.uses_account" class="space-y-1 text-sm">
            <span class="font-medium">Alamat server{{ driver.default_url ? ' (opsional)' : '' }}</span>
            <input v-model="form.url" class="field" :placeholder="driver.default_url ?? 'http://localhost:1234/v1'" @input="form.is_local = isThisComputer(form.url)" />
            <span v-if="form.errors.url" class="text-red-700 dark:text-red-400">{{ form.errors.url }}</span>
        </label>

        <label v-if="!driver.uses_account" class="space-y-1 text-sm">
            <span class="font-medium">API key{{ driver.requires_api_key ? '' : ' (opsional)' }}</span>
            <input v-model="form.api_key" type="password" class="field" autocomplete="off" :placeholder="provider?.has_api_key ? 'Sudah diisi. Kosongkan kalau tidak diubah.' : ''" />
            <span v-if="form.errors.api_key" class="text-red-700 dark:text-red-400">{{ form.errors.api_key }}</span>
        </label>

        <div class="space-y-2 text-sm sm:col-span-2">
            <label v-if="!driver.uses_account" class="flex items-start gap-2">
                <input v-model="form.is_local" type="checkbox" class="mt-1" />
                <span>
                    Berjalan di PC ini
                    <span class="block text-stone-500">Provider ini boleh membaca ingatan “Hanya model lokal” dan semua percakapan lama.</span>
                </span>
            </label>
            <label v-if="provider" class="flex items-center gap-2">
                <input v-model="form.is_active" type="checkbox" />
                Aktif
            </label>
        </div>

        <div class="flex gap-2 sm:col-span-2">
            <button class="button button-primary" :disabled="form.processing">{{ provider ? 'Simpan' : 'Tambah provider' }}</button>
            <button type="button" class="button" @click="$emit('cancel')">Batal</button>
        </div>
    </form>
</template>
