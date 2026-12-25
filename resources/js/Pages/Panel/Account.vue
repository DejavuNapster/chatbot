<script setup>
import { Link, useForm, usePage } from '@inertiajs/vue3';
import PanelLayout from '../../Components/PanelLayout.vue';
import PasswordField from '../../Components/PasswordField.vue';

const profile = useForm({ name: usePage().props.user.name });
const security = useForm({ current_password: '', password: '', password_confirmation: '' });

function savePassword() {
    security.put('/panel/account/password', { preserveScroll: true, onSuccess: () => security.reset() });
}
</script>

<template>
    <PanelLayout title="Akun" description="Nama dan kata sandi untuk membuka aplikasi ini.">
        <form class="panel-card" @submit.prevent="profile.patch('/panel/account/name', { preserveScroll: true })">
            <h2 class="font-semibold">Nama</h2>
            <div class="flex max-w-sm gap-2">
                <input v-model="profile.name" class="field" maxlength="50" required autocomplete="username" aria-label="Nama" />
                <button class="button button-primary" :disabled="profile.processing">Simpan</button>
            </div>
            <p v-if="profile.errors.name" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ profile.errors.name }}</p>
        </form>

        <form class="panel-card" @submit.prevent="savePassword">
            <h2 class="font-semibold">Kata sandi</h2>
            <div class="grid max-w-sm gap-4">
                <PasswordField v-model="security.current_password" label="Kata sandi sekarang" autocomplete="current-password" :error="security.errors.current_password" />
                <PasswordField v-model="security.password" label="Kata sandi baru, minimal 8 huruf" autocomplete="new-password" :error="security.errors.password" />
                <PasswordField v-model="security.password_confirmation" label="Ulangi kata sandi baru" autocomplete="new-password" />
                <button class="button button-primary w-fit" :disabled="security.processing">Ganti kata sandi</button>
            </div>
        </form>

        <section class="flex flex-wrap items-center gap-3 rounded-xl border border-stone-200 bg-white p-5 dark:border-stone-800 dark:bg-stone-900">
            <p class="min-w-0 flex-1 basis-56 text-sm text-stone-600 dark:text-stone-400">Browser ini tetap masuk selama 30 hari sejak terakhir dipakai.</p>
            <Link href="/logout" method="post" as="button" class="button">Keluar</Link>
        </section>
    </PanelLayout>
</template>
