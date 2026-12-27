<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

defineProps({ browser: { type: Object, required: true } });

const isDeleting = ref(false);

function setAccess(event) {
    router.put('/settings/browser-access', { access: event.target.value }, { preserveScroll: true });
}

const revoke = (site) => router.delete(`/settings/browser-sites/${site.id}`, { preserveScroll: true });

function destroyData() {
    router.delete('/settings/browser', { preserveScroll: true, onFinish: () => (isDeleting.value = false) });
}
</script>

<template>
    <section class="space-y-4" aria-labelledby="judul-browser">
        <header>
            <h2 id="judul-browser" class="font-semibold">Browser</h2>
            <p class="text-sm text-stone-500">Jendela terpisah dari browser harian Anda, dengan login sendiri.</p>
        </header>

        <div class="divide-y divide-stone-200 rounded-xl border border-stone-200 bg-white dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
            <label class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4">
                <span class="min-w-0 flex-1 basis-64">
                    <span class="font-medium">Memakai browser</span>
                    <span class="block text-sm text-stone-500">{{ browser.is_installed ? 'Setiap situs baru dan tindakan penting tetap menunggu persetujuan Anda.' : 'Chrome dan Edge tidak ditemukan di PC ini. Pasang salah satunya dulu.' }}</span>
                </span>
                <select class="field w-auto" :value="browser.access" @change="setAccess">
                    <option value="local">Hanya model lokal</option>
                    <option value="all">Semua model</option>
                    <option value="off">Mati</option>
                </select>
            </label>
            <div v-for="site in browser.sites" :key="site.id" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3">
                <p class="min-w-0 flex-1 basis-64 break-words">
                    {{ site.site }}
                    <span class="block text-sm text-stone-500">Diizinkan di percakapan ini, untuk {{ site.for_online ? 'semua model' : 'model lokal' }}</span>
                </p>
                <button type="button" class="button" :aria-label="`Cabut izin ${site.site}`" @click="revoke(site)">Cabut</button>
            </div>
            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4">
                <p class="min-w-0 flex-1 basis-64">
                    <span class="font-medium">Data browser</span>
                    <span class="block text-sm text-stone-500">{{ browser.has_data ? 'Login, cookie, dan riwayat di jendela browser AI.' : 'Belum ada yang tersimpan.' }}</span>
                </p>
                <template v-if="isDeleting">
                    <span class="text-sm" role="alert">Tutup jendelanya dan hapus semua login di sana?</span>
                    <button type="button" class="button text-red-700 dark:text-red-400" @click="destroyData">Ya, hapus</button>
                    <button type="button" class="button" @click="isDeleting = false">Batal</button>
                </template>
                <button v-else type="button" class="button" :disabled="!browser.has_data" @click="isDeleting = true">Hapus data browser</button>
            </div>
        </div>
    </section>
</template>
