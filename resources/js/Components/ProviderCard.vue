<script setup>
import { router, useForm } from '@inertiajs/vue3';
import { computed, onMounted, ref } from 'vue';
import { ACCOUNTS, describeUsage } from '../lib/connect';
import { get } from '../lib/http';
import { matches } from '../lib/search';
import AccountSignIn from './AccountSignIn.vue';
import LoadingModal from './LoadingModal.vue';
import ProviderForm from './ProviderForm.vue';

const props = defineProps({
    provider: { type: Object, required: true },
    drivers: { type: Array, required: true },
});

const url = `/settings/providers/${props.provider.id}`;
const keepPlace = { preserveScroll: true, preserveState: true };
const withModal = { ...keepPlace, showProgress: false };

const isEditing = ref(false);
const isDeleting = ref(false);
const isSigningIn = ref(false);
const working = ref('');
const search = ref('');
const usage = ref('');

const driver = computed(() => props.drivers.find(({ value }) => value === props.provider.driver));
const models = computed(() => props.provider.models.filter(({ model }) => matches(search.value, model)));

function contact(action) {
    working.value = action;
    router.post(`${url}/${action}`, {}, { ...(action === 'fetch-models' ? withModal : keepPlace), onFinish: () => (working.value = '') });
}

function updateModel(model, changes) {
    router.patch(`/settings/models/${model.id}`, changes, keepPlace);
}

function removeModel(model) {
    router.delete(`/settings/models/${model.id}`, keepPlace);
}

const manual = useForm({ model: '' });

function addModel() {
    manual.post(`${url}/models`, { ...withModal, onSuccess: () => manual.reset() });
}

onMounted(async () => {
    if (!ACCOUNTS[props.provider.driver]?.reportsUsage) {
        return;
    }

    usage.value = 'Memeriksa sisa kuota…';

    try {
        usage.value = describeUsage((await get(`/settings/accounts/${props.provider.driver}/usage`)).usage);
    } catch (error) {
        usage.value = error.message;
    }
});

/** Isi modal selama model sedang ditambahkan, atau null kalau tidak ada yang berjalan. */
const loading = computed(() => {
    if (working.value === 'fetch-models') {
        return {
            title: 'Mengambil daftar model',
            detail: `Meminta daftar model dari ${props.provider.name}, lalu menyimpannya.`,
            slowDetail: 'Servernya lambat menjawab. Kalau tetap tidak ada jawaban, prosesnya berhenti sendiri.',
        };
    }

    return manual.processing ? { title: 'Menambahkan model', detail: `Menyimpan ${manual.model} ke ${props.provider.name}.` } : null;
});
</script>

<template>
    <section class="space-y-4 rounded-xl border border-stone-200 bg-white p-5 dark:border-stone-800 dark:bg-stone-900">
        <ProviderForm v-if="isEditing" :provider="provider" :drivers="drivers" @saved="isEditing = false" @cancel="isEditing = false" />

        <div v-else class="flex flex-wrap items-center gap-2">
            <div class="min-w-0 flex-1">
                <h2 class="truncate font-semibold">{{ provider.name }}</h2>
                <p class="truncate text-sm text-stone-500">
                    {{ provider.is_active ? '' : 'Nonaktif · ' }}{{ provider.is_local ? 'Di PC ini · ' : '' }}{{ provider.url ?? driver.label }}
                </p>
                <p v-if="usage" class="text-sm text-stone-500" role="status">{{ usage }}</p>
            </div>
            <button type="button" class="button" :disabled="working !== ''" @click="contact('test')">{{ working === 'test' ? 'Menguji…' : 'Tes koneksi' }}</button>
            <button type="button" class="button" :disabled="working === 'test'" @click="contact('fetch-models')">Ambil daftar model</button>
            <button v-if="driver.uses_account" type="button" class="button" :aria-expanded="isSigningIn" @click="isSigningIn = !isSigningIn">Login</button>
            <button type="button" class="button" @click="isEditing = true">Ubah</button>
            <template v-if="isDeleting">
                <button type="button" class="button text-red-700 dark:text-red-400" @click="router.delete(url, { preserveScroll: true })">Ya, hapus</button>
                <button type="button" class="button" @click="isDeleting = false">Batal</button>
            </template>
            <button v-else type="button" class="button" @click="isDeleting = true">Hapus</button>
        </div>

        <AccountSignIn v-if="isSigningIn" :driver="provider.driver" action="Selesai" @ready="isSigningIn = false" @cancel="isSigningIn = false" />

        <input v-if="provider.models.length > 10" v-model="search" type="search" class="field" placeholder="Cari model…" aria-label="Cari model" />

        <div v-if="provider.models.length" class="relative max-h-96 overflow-auto">
            <table class="w-full text-left text-sm">
                <thead class="text-stone-500">
                    <tr>
                        <th class="py-1 pr-3 font-medium">Model</th>
                        <th class="px-3 py-1 font-medium">Tampilkan</th>
                        <th class="px-3 py-1 font-medium">Bisa membaca gambar</th>
                        <th class="px-3 py-1 font-medium">Bisa memakai alat</th>
                        <th class="px-3 py-1 font-medium">Bawaan</th>
                        <th class="py-1 pl-3"><span class="sr-only">Hapus</span></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="model in models" :key="model.id" class="border-t border-stone-100 dark:border-stone-800">
                        <td class="py-1.5 pr-3 break-all">{{ model.label ?? model.model }}</td>
                        <td class="px-3">
                            <input type="checkbox" :checked="model.is_enabled" :aria-label="`Tampilkan ${model.model}`" @change="updateModel(model, { is_enabled: $event.target.checked })" />
                        </td>
                        <td class="px-3">
                            <input
                                type="checkbox"
                                :checked="model.supports_images"
                                :aria-label="`${model.model} bisa membaca gambar`"
                                @change="updateModel(model, { supports_images: $event.target.checked })"
                            />
                        </td>
                        <td class="px-3">
                            <input
                                type="checkbox"
                                :checked="model.supports_tools"
                                :aria-label="`${model.model} bisa memakai alat`"
                                @change="updateModel(model, { supports_tools: $event.target.checked })"
                            />
                        </td>
                        <td class="px-3">
                            <input type="radio" name="default-model" :checked="model.is_default" :aria-label="`Jadikan ${model.model} bawaan`" @change="updateModel(model, { is_default: true })" />
                        </td>
                        <td class="pl-3 text-right"><button type="button" :aria-label="`Hapus ${model.model}`" @click="removeModel(model)">×</button></td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-else class="text-sm text-stone-500">Belum ada model. Klik “Ambil daftar model” atau isi ID model di bawah.</p>

        <form class="flex gap-2" @submit.prevent="addModel">
            <input v-model="manual.model" class="field" placeholder="ID model" aria-label="ID model" />
            <button class="button">Tambah manual</button>
        </form>
        <p v-if="manual.errors.model" class="text-sm text-red-700 dark:text-red-400">{{ manual.errors.model }}</p>

        <LoadingModal v-if="loading" v-bind="loading" />
    </section>
</template>
