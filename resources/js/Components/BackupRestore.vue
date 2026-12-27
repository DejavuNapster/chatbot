<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import { post, RequestFailed } from '../lib/http';
import { formatTime } from '../lib/panel';
import { formatSize } from '../lib/plan';
import LoadingModal from './LoadingModal.vue';
import PasswordField from './PasswordField.vue';

const props = defineProps({ maxBytes: { type: Number, required: true } });
const emit = defineEmits(['restored']);

const file = ref(null);
const password = ref('');
const problem = ref('');
const opened = ref(null);
const work = ref(null);

const WORKING = {
    open: { title: 'Membuka cadangan', detail: 'Isinya sedang diperiksa. Data Anda belum berubah.' },
    restore: { title: 'Memulihkan data', detail: 'Jangan tutup aplikasi sampai selesai.' },
};

function choose(event) {
    [file.value] = event.target.files;
    event.target.value = '';
    problem.value = file.value?.size > props.maxBytes ? `File cadangan maksimal ${formatSize(props.maxBytes)}.` : '';
}

async function open() {
    const body = new FormData();
    body.append('file', file.value);
    body.append('password', password.value);
    work.value = 'open';
    problem.value = '';

    try {
        opened.value = await (await post('/panel/backup/preview', body)).json();
        password.value = '';
    } catch (error) {
        problem.value = error instanceof RequestFailed ? error.message : 'Filenya gagal dibaca. Pilih lagi filenya.';
    } finally {
        work.value = null;
    }
}

function restore() {
    router.post(`/panel/backup/${opened.value.id}/restore`, {}, {
        onStart: () => (work.value = 'restore'),
        onFinish: () => (work.value = null),
        onSuccess: () => {
            close();
            emit('restored');
        },
    });
}

function close() {
    opened.value = file.value = null;
}
</script>

<template>
    <section class="panel-card" aria-labelledby="judul-pulihkan">
        <div class="space-y-1">
            <h2 id="judul-pulihkan" class="font-semibold">Pulihkan dari cadangan</h2>
            <p v-if="opened" class="text-sm text-stone-600 dark:text-stone-400">
                {{ file.name }}<template v-if="opened.made_at">, dibuat {{ formatTime(opened.made_at) }}</template><template v-if="opened.version"> dengan versi {{ opened.version }}</template>.
            </p>
            <p v-else class="text-sm text-stone-600 dark:text-stone-400">Isinya ditampilkan dulu. Data Anda baru diganti setelah Anda menyetujuinya.</p>
        </div>

        <template v-if="opened">
            <table class="w-full max-w-md text-sm">
                <thead class="text-stone-600 dark:text-stone-400">
                    <tr class="border-b border-stone-200 dark:border-stone-800">
                        <th class="py-2 text-left font-medium"><span class="sr-only">Jenis</span></th>
                        <th class="py-2 text-right font-medium">Sekarang</th>
                        <th class="py-2 text-right font-medium">Di cadangan</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="{ label, backup, current } in opened.rows" :key="label" class="border-b border-stone-200 last:border-0 dark:border-stone-800">
                        <th scope="row" class="py-2 text-left font-normal">{{ label }}</th>
                        <td class="py-2 text-right tabular-nums">{{ current.toLocaleString('id-ID') }}</td>
                        <td class="py-2 text-right font-medium tabular-nums">{{ backup.toLocaleString('id-ID') }}</td>
                    </tr>
                </tbody>
            </table>

            <div class="space-y-2 text-sm">
                <p>Semua data di kolom <strong>Sekarang</strong> akan diganti, bukan digabungkan. Akun login, folder, dan izin PC ini tidak berubah.</p>
                <p v-if="opened.servers">Server alat harus disambungkan lagi di halaman Alat sebelum bisa dipakai.</p>
                <p v-if="opened.no_longer_local.length">{{ opened.no_longer_local.join(', ') }} tidak berjalan di PC ini, jadi tidak lagi ditandai sebagai model lokal. Anda bisa menandainya lagi di halaman Model.</p>
            </div>

            <div class="flex flex-wrap gap-2">
                <button type="button" class="button button-primary" :disabled="work !== null" @click="restore">Pulihkan</button>
                <button type="button" class="button" :disabled="work !== null" @click="close">Batal</button>
            </div>
        </template>

        <form v-else class="space-y-4" @submit.prevent="open">
            <div class="flex flex-wrap items-center gap-3">
                <label class="button cursor-pointer focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-teal-600">
                    Pilih file<input type="file" class="sr-only" accept=".chatbot" @change="choose" />
                </label>
                <p class="min-w-0 flex-1 basis-56 text-sm break-words text-stone-600 dark:text-stone-400">{{ file ? `${file.name}, ${formatSize(file.size)}` : 'File berakhiran .chatbot' }}</p>
            </div>
            <div class="max-w-sm">
                <PasswordField v-model="password" label="Kata sandi cadangan" autocomplete="off" :error="problem" />
            </div>
            <button class="button" :disabled="!file || file.size > maxBytes || !password || work !== null">Periksa isinya</button>
        </form>

        <LoadingModal v-if="work" v-bind="WORKING[work]" />
    </section>
</template>
