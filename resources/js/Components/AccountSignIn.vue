<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { ACCOUNTS, signedInAs, signInState } from '../lib/connect';
import { get, post } from '../lib/http';

const props = defineProps({
    driver: { type: String, required: true },
    action: { type: String, required: true },
    isWorking: { type: Boolean, default: false },
});

defineEmits(['ready', 'cancel']);

const account = ACCOUNTS[props.driver];
const url = `/settings/accounts/${props.driver}`;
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

const check = () => run('check', () => get(url));
const signIn = () => run('login', async () => (await post(`${url}/sign-in`, {}, leaving.signal)).json());

onMounted(check);
onBeforeUnmount(() => leaving.abort());
</script>

<template>
    <div class="space-y-4 text-sm">
        <p>{{ account.intro }} Aplikasi ini tidak pernah melihat atau menyimpan data login Anda.</p>

        <p v-if="task === 'check'" role="status">Memeriksa {{ account.program }}…</p>
        <p v-else-if="task === 'login'" role="status">Selesaikan login di halaman {{ account.page }} yang terbuka di browser. Setelah itu, kembali ke sini.</p>
        <template v-else-if="state === 'missing'">
            <p>{{ account.program }} belum terpasang. Buka PowerShell, jalankan perintah resmi ini, lalu klik Periksa lagi.</p>
            <code class="block rounded-lg bg-stone-100 p-3 select-all dark:bg-stone-800">{{ account.install }}</code>
            <a :href="account.installUrl" target="_blank" rel="noopener noreferrer" class="underline">Panduan pemasangan</a>
        </template>
        <p v-else-if="state === 'signed-out'">Anda belum login. Login ini juga berlaku untuk {{ account.program }} di luar aplikasi ini.</p>
        <p v-else-if="state === 'other-account'">{{ account.program }} sedang memakai akun API, bukan langganan. Login dengan langganan juga mengganti akun {{ account.program }} di luar aplikasi ini.</p>
        <template v-else-if="state === 'ready'">
            <p class="rounded-lg border border-teal-300 bg-teal-50 p-3 text-teal-900 dark:border-teal-900 dark:bg-teal-950 dark:text-teal-200" role="status">{{ signedInAs(driver, status.plan) }}</p>
            <p>{{ account.dataNote }}</p>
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
