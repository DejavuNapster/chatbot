<script setup>
import { router } from '@inertiajs/vue3';
import { ref } from 'vue';
import BackupMaker from '../../Components/BackupMaker.vue';
import BackupRestore from '../../Components/BackupRestore.vue';
import LoadingModal from '../../Components/LoadingModal.vue';
import PanelLayout from '../../Components/PanelLayout.vue';
import { formatTime } from '../../lib/panel';
import { formatSize } from '../../lib/plan';

defineProps({
    maxBytes: { type: Number, required: true },
    previous: { type: Object, default: null },
});

const mode = ref('view');
const isReverting = ref(false);

function revert() {
    router.post('/panel/backup/previous', {}, { onStart: () => (isReverting.value = true), onSuccess: showResult, onFinish: stop });
}

function forget() {
    router.delete('/panel/backup/previous', { preserveScroll: true, onFinish: stop });
}

/** Yang bergulir adalah isi halamannya, bukan jendelanya, jadi Inertia tidak menggulirnya sendiri. */
function showResult() {
    document.querySelector('main').scrollTo(0, 0);
}

function stop() {
    isReverting.value = false;
    mode.value = 'view';
}
</script>

<template>
    <PanelLayout title="Cadangan" description="Simpan semua data Anda ke satu file terkunci, lalu pulihkan di PC ini atau PC lain.">
        <BackupMaker />
        <BackupRestore :max-bytes="maxBytes" @restored="showResult" />

        <section v-if="previous" class="panel-card" aria-labelledby="judul-sebelumnya">
            <div class="space-y-1">
                <h2 id="judul-sebelumnya" class="font-semibold">Data sebelumnya</h2>
                <p class="text-sm text-stone-600 dark:text-stone-400">Data Anda sebelum pemulihan pada {{ formatTime(previous.made_at) }}, {{ formatSize(previous.size) }}. Hanya satu yang disimpan, dan pemulihan berikutnya menggantikannya.</p>
            </div>
            <div v-if="mode === 'view'" class="flex flex-wrap gap-2">
                <button type="button" class="button" @click="mode = 'revert'">Kembalikan</button>
                <button type="button" class="button" @click="mode = 'delete'">Hapus</button>
            </div>
            <div v-else class="flex flex-wrap items-center gap-2 text-sm">
                <template v-if="mode === 'revert'">
                    <span role="alert">Kembalikan data ini? Percakapan dan perubahan sesudah pemulihan akan hilang.</span>
                    <button type="button" class="button text-red-700 dark:text-red-400" @click="revert">Ya, kembalikan</button>
                </template>
                <template v-else>
                    <span role="alert">Hapus data ini? Pemulihan terakhir tidak bisa dibatalkan lagi.</span>
                    <button type="button" class="button text-red-700 dark:text-red-400" @click="forget">Ya, hapus</button>
                </template>
                <button type="button" class="button" @click="mode = 'view'">Batal</button>
            </div>
        </section>

        <LoadingModal v-if="isReverting" title="Mengembalikan data" detail="Jangan tutup aplikasi sampai selesai." />
    </PanelLayout>
</template>
