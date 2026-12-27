<script setup>
import { ref } from 'vue';
import { post, RequestFailed } from '../lib/http';
import LoadingModal from './LoadingModal.vue';
import PasswordField from './PasswordField.vue';

const password = ref('');
const confirmation = ref('');
const problem = ref('');
const isWorking = ref(false);
const isDone = ref(false);

async function make() {
    isWorking.value = true;
    isDone.value = false;
    problem.value = '';

    try {
        const { url } = await (await post('/panel/backup', { password: password.value, password_confirmation: confirmation.value })).json();
        password.value = confirmation.value = '';
        isDone.value = true;
        window.location.assign(url);
    } catch (error) {
        problem.value = error instanceof RequestFailed ? error.message : 'Cadangan gagal dibuat. Coba lagi.';
    } finally {
        isWorking.value = false;
    }
}
</script>

<template>
    <form class="panel-card" @submit.prevent="make">
        <div class="space-y-1">
            <h2 class="font-semibold">Buat cadangan</h2>
            <p class="text-sm text-stone-600 dark:text-stone-400">Berisi percakapan, file, ingatan, skill, model, API key, dan server alat. Akun login, folder, dan izin PC tidak ikut.</p>
        </div>
        <div class="grid max-w-sm gap-4">
            <PasswordField v-model="password" label="Kata sandi cadangan, minimal 12 huruf" autocomplete="off" :error="problem" />
            <PasswordField v-model="confirmation" label="Ulangi kata sandi cadangan" autocomplete="off" />
        </div>
        <p class="text-sm text-stone-600 dark:text-stone-400">Catat kata sandinya di tempat aman. Kalau lupa, file cadangannya tidak bisa dibuka oleh siapa pun.</p>
        <div class="flex flex-wrap items-center gap-3">
            <button class="button button-primary" :disabled="isWorking">Buat dan unduh</button>
            <p v-if="isDone" class="text-sm text-teal-800 dark:text-teal-400" role="status">Cadangan dibuat. Periksa folder unduhan Anda.</p>
        </div>
        <LoadingModal v-if="isWorking" title="Membuat cadangan" detail="Data Anda sedang disalin dan dikunci." slow-detail="File Anda cukup banyak, jadi ini bisa beberapa menit." />
    </form>
</template>
