<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import MemoryRow from '../Components/MemoryRow.vue';
import { matches } from '../lib/search';

const props = defineProps({
    memories: { type: Array, required: true },
    used: { type: Number, required: true },
    limits: { type: Object, required: true },
});

const form = useForm({ text: '', local_only: false });
const search = ref('');

const shown = computed(() => props.memories.filter(({ text }) => matches(search.value, text)));

const number = (value) => value.toLocaleString('id-ID');

function add() {
    form.post('/memories', { preserveScroll: true, onSuccess: () => form.reset() });
}
</script>

<template>
    <main class="mx-auto max-w-3xl space-y-6 px-4 py-8">
        <Head title="Ingatan" />

        <header class="flex flex-wrap items-center gap-3">
            <h1 class="flex-1 text-xl font-semibold">Ingatan</h1>
            <Link href="/" class="button">Kembali ke obrolan</Link>
        </header>

        <p class="text-sm text-stone-500 dark:text-stone-400">
            Fakta tentang Anda yang diketahui model di semua percakapan. Ingatan bertanda “Hanya model lokal” tidak pernah dikirim ke model online.
        </p>

        <form class="space-y-3 rounded-xl border border-stone-200 bg-white p-4 dark:border-stone-800 dark:bg-stone-900" @submit.prevent="add">
            <div class="flex flex-wrap gap-2">
                <input v-model="form.text" class="field flex-1 basis-64" :maxlength="limits.fact" required placeholder="Tambah ingatan, misalnya: Saya bekerja di shift pagi." aria-label="Ingatan baru" />
                <button class="button button-primary" :disabled="form.processing">Tambah</button>
            </div>
            <p v-if="form.errors.text" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ form.errors.text }}</p>
            <label class="flex w-fit items-center gap-2 text-sm">
                <input v-model="form.local_only" type="checkbox" />
                Hanya model lokal
            </label>
        </form>

        <div class="flex flex-wrap items-center gap-3">
            <input v-model="search" type="search" class="field flex-1 basis-64" placeholder="Cari ingatan…" aria-label="Cari ingatan" />
            <p class="text-sm text-stone-500 dark:text-stone-400">{{ number(used) }} dari {{ number(limits.total) }} huruf</p>
        </div>

        <ul v-if="shown.length" class="divide-y divide-stone-200 rounded-xl border border-stone-200 bg-white dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
            <MemoryRow v-for="memory in shown" :key="memory.id" :memory="memory" :max-length="limits.fact" />
        </ul>
        <p v-else class="py-10 text-center text-stone-500">
            {{ memories.length ? 'Tidak ada ingatan yang cocok.' : 'Belum ada ingatan. Ceritakan sesuatu tentang Anda di obrolan, atau tambahkan di sini.' }}
        </p>
    </main>
</template>
