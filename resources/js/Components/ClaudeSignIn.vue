<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { planName, signInState } from '../lib/connect';
import { get, post } from '../lib/http';

defineProps({
    action: { type: String, required: true },
    isWorking: { type: Boolean, default: false },
});

defineEmits(['ready', 'cancel']);

const status = ref(null);
const task = ref('');
const problem = ref('');
const state = computed(() => signInState(status.value));

const leaving = new AbortController();

async function run(name, action) {
    task.value = name;
    problem.value = '';

    try {
        status.value = await action();
    } catch (error) {
        if (!leaving.signal.aborted) {
            problem.value = error.message;
        }
    } finally {
        task.value = '';
    }
}

const check = () => run('check', () => get('/settings/accounts/claude-subscription'));
const signIn = () => run('login', async () => (await post('/settings/accounts/claude-subscription/sign-in', {}, leaving.signal)).json());

onMounted(check);
onBeforeUnmount(() => leaving.abort());
</script>

<template>
    <div class="space-y-4 text-sm">
        <p>Claude dipakai lewat Claude Code, program resmi Anthropic di PC ini. Aplikasi ini tidak pernah melihat atau menyimpan data login Anda.</p>

        <p v-if="task === 'check'" role="status">Memeriksa Claude Code…</p>
        <p v-else-if="task === 'login'" role="status">Selesaikan login di halaman Anthropic yang terbuka di browser. Setelah itu, kembali ke sini.</p>
        <template v-else-if="state === 'missing'">
            <p>Claude Code belum terpasang. Buka PowerShell, jalankan perintah resmi ini, lalu klik Periksa lagi.</p>
            <code class="block rounded-lg bg-stone-100 p-3 select-all dark:bg-stone-800">irm https://claude.ai/install.ps1 | iex</code>
            <a href="https://code.claude.com/docs/en/setup" target="_blank" rel="noopener noreferrer" class="underline">Panduan pemasangan</a>
        </template>
        <p v-else-if="state === 'signed-out'">Anda belum login. Login ini juga berlaku untuk Claude Code di luar aplikasi ini.</p>
        <p v-else-if="state === 'other-account'">Claude Code sedang memakai akun API, bukan langganan. Login dengan langganan juga mengganti akun Claude Code di luar aplikasi ini.</p>
        <template v-else-if="state === 'ready'">
            <p class="rounded-lg border border-teal-300 bg-teal-50 p-3 text-teal-900 dark:border-teal-900 dark:bg-teal-950 dark:text-teal-200" role="status">Sudah login dengan langganan {{ planName(status.plan) }}.</p>
            <p>Jatahnya dibagi dengan pemakaian Claude Anda yang lain. Selain isi obrolan, Claude Code mengirim email akun, tanggal, dan versi Windows ke Anthropic.</p>
        </template>

        <p v-if="problem" class="rounded-lg border border-red-300 bg-red-50 p-3 text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">{{ problem }}</p>

        <div class="flex flex-wrap items-center justify-end gap-2">
            <slot />
            <button type="button" class="button" :disabled="isWorking" @click="$emit('cancel')">Batal</button>
            <button v-if="state !== 'ready'" type="button" class="button" :disabled="task !== ''" @click="check">Periksa lagi</button>
            <button v-if="state === 'signed-out' || state === 'other-account'" type="button" class="button button-primary" :disabled="task !== ''" @click="signIn">{{ task === 'login' ? 'Menunggu login…' : 'Login' }}</button>
            <button v-if="state === 'ready'" type="button" class="button button-primary" :disabled="isWorking" @click="$emit('ready')">{{ isWorking ? 'Mengambil daftar model…' : action }}</button>
        </div>
    </div>
</template>
