<script setup>
import { router } from '@inertiajs/vue3';

defineProps({ desktop: { type: Object, required: true } });

function setAccess(event) {
    router.put('/settings/desktop-access', { access: event.target.value }, { preserveScroll: true });
}

function setPictures(event) {
    router.put('/settings/desktop-pictures', { enabled: event.target.checked }, { preserveScroll: true });
}

const revoke = (app) => router.delete(`/settings/desktop-apps/${app.id}`, { preserveScroll: true });
</script>

<template>
    <section class="space-y-4" aria-labelledby="judul-aplikasi">
        <header>
            <h2 id="judul-aplikasi" class="font-semibold">Aplikasi</h2>
            <p class="text-sm text-stone-500">Aplikasi Windows yang dibuka, dibaca, dan dipakai AI atas permintaan Anda.</p>
        </header>

        <div class="divide-y divide-stone-200 rounded-xl border border-stone-200 bg-white dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
            <label class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4">
                <span class="min-w-0 flex-1 basis-64">
                    <span class="font-medium">Memakai aplikasi</span>
                    <span class="block text-sm text-stone-500">Setiap aplikasi baru dan tindakan penting tetap menunggu persetujuan Anda. Browser harian, PowerShell, File Explorer, dan aplikasi kata sandi selalu ditolak.</span>
                </span>
                <select class="field w-auto" :value="desktop.access" @change="setAccess">
                    <option value="local">Hanya model lokal</option>
                    <option value="all">Semua model</option>
                    <option value="off">Mati</option>
                </select>
            </label>
            <label class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-4">
                <span class="min-w-0 flex-1 basis-64">
                    <span class="font-medium">Membaca dari tangkapan layar</span>
                    <span class="block text-sm text-stone-500">Untuk aplikasi yang isinya tidak bisa dibaca sebagai teks. Yang ditangkap hanya jendela aplikasi yang Anda izinkan, dan gambarnya tidak disimpan di riwayat. Model online yang bisa melihat gambar ikut menerimanya.</span>
                </span>
                <input type="checkbox" class="size-5 accent-teal-700" :checked="desktop.pictures" :disabled="desktop.access === 'off'" @change="setPictures" />
            </label>
            <div v-for="app in desktop.apps" :key="app.id" class="flex flex-wrap items-center gap-x-4 gap-y-2 px-5 py-3">
                <p class="min-w-0 flex-1 basis-64 break-words">
                    {{ app.name }}
                    <span class="block text-sm text-stone-500">Diizinkan di percakapan ini, untuk {{ app.for_online ? 'semua model' : 'model lokal' }}</span>
                </p>
                <button type="button" class="button" :aria-label="`Cabut izin ${app.name}`" @click="revoke(app)">Cabut</button>
            </div>
        </div>
    </section>
</template>
