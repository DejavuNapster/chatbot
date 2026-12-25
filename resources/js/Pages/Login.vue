<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import AppMark from '../Components/AppMark.vue';
import PasswordField from '../Components/PasswordField.vue';

const props = defineProps({ isNew: { type: Boolean, required: true } });

const form = useForm({ name: '', password: '', password_confirmation: '' });

function submit() {
    form.post(props.isNew ? '/login/create' : '/login', { onError: () => form.reset('password', 'password_confirmation') });
}
</script>

<template>
    <main class="grid min-h-dvh place-items-center px-4 py-10">
        <Head :title="isNew ? 'Buat akun' : 'Login'" />

        <div class="w-full max-w-sm space-y-8">
            <header class="space-y-4 text-center">
                <AppMark class="mx-auto size-11" />
                <div class="space-y-1.5">
                    <h1 class="font-serif text-4xl">{{ isNew ? 'Buat akun Anda' : 'Selamat datang kembali' }}</h1>
                    <p class="text-sm text-stone-600 dark:text-stone-400">
                        {{ isNew ? 'Cukup sekali. Percakapan dan pengaturan yang sudah ada tetap tersimpan.' : 'Masuk untuk melanjutkan obrolan.' }}
                    </p>
                </div>
            </header>

            <form class="space-y-4 rounded-2xl border border-stone-200 bg-white p-6 shadow-sm dark:border-stone-800 dark:bg-stone-900" @submit.prevent="submit">
                <div class="space-y-1.5">
                    <label for="nama" class="block text-sm font-medium">Nama</label>
                    <input id="nama" v-model="form.name" class="field" autocomplete="username" maxlength="50" required autofocus :aria-invalid="!!form.errors.name" :aria-describedby="form.errors.name ? 'nama-masalah' : undefined" />
                    <p v-if="form.errors.name" id="nama-masalah" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ form.errors.name }}</p>
                </div>
                <PasswordField v-model="form.password" :label="isNew ? 'Kata sandi, minimal 8 huruf' : 'Kata sandi'" :error="form.errors.password" :autocomplete="isNew ? 'new-password' : 'current-password'" />
                <PasswordField v-if="isNew" v-model="form.password_confirmation" label="Ulangi kata sandi" autocomplete="new-password" />
                <button class="button button-primary w-full py-2.5" :disabled="form.processing">{{ isNew ? 'Buat akun' : 'Login' }}</button>
            </form>

            <p class="text-center text-xs text-stone-500 dark:text-stone-400">
                {{ isNew ? 'Kata sandi disimpan teracak, hanya di PC ini.' : 'Lupa kata sandi? Klik dua kali atur-ulang-sandi.bat di folder aplikasi.' }}
            </p>
        </div>
    </main>
</template>
