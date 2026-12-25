<script setup>
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import SkillForm from '../Components/SkillForm.vue';
import SkillRow from '../Components/SkillRow.vue';
import { matches } from '../lib/search';

const props = defineProps({
    skills: { type: Array, required: true },
    limit: { type: Number, required: true },
});

const form = useForm({ name: '', when_to_use: '', steps: '', local_only: false });
const isAdding = ref(false);
const search = ref('');

const shown = computed(() => props.skills.filter(({ name, when_to_use }) => matches(search.value, name, when_to_use)));

function add() {
    form.post('/skills', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            isAdding.value = false;
        },
    });
}
</script>

<template>
    <main class="mx-auto max-w-3xl space-y-6 px-4 py-8">
        <Head title="Jurus" />

        <header class="flex flex-wrap items-center gap-3">
            <h1 class="flex-1 text-xl font-semibold">Jurus</h1>
            <Link href="/" class="button">Kembali ke obrolan</Link>
        </header>

        <div class="space-y-2 text-sm text-stone-500 dark:text-stone-400">
            <p>
                Cara kerja yang Anda ajarkan sekali, lalu bisa dipakai lagi dengan model apa pun. Setelah sebuah tugas selesai di obrolan, tulis “jadikan ini jurus”. Untuk memakainya, ketik <kbd class="font-mono">/</kbd> di kolom pesan
                atau minta seperti biasa.
            </p>
            <p>Jurus tidak menambah izin: perubahan file dan perintah tetap menunggu persetujuan Anda. Jurus bertanda “Hanya model lokal” tidak pernah dikirim ke model online.</p>
        </div>

        <div class="rounded-xl border border-stone-200 bg-white p-4 dark:border-stone-800 dark:bg-stone-900">
            <SkillForm v-if="isAdding" :form="form" can-cancel @submit="add" @cancel="isAdding = false" />
            <button v-else type="button" class="button button-primary" @click="isAdding = true">Tulis jurus baru</button>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <input v-model="search" type="search" class="field flex-1 basis-64" placeholder="Cari jurus…" aria-label="Cari jurus" />
            <p class="text-sm text-stone-500 dark:text-stone-400">{{ skills.length }} dari {{ limit }} jurus</p>
        </div>

        <ul v-if="shown.length" class="divide-y divide-stone-200 rounded-xl border border-stone-200 bg-white dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
            <SkillRow v-for="skill in shown" :key="skill.id" :skill="skill" />
        </ul>
        <p v-else class="py-10 text-center text-stone-500">{{ skills.length ? 'Tidak ada jurus yang cocok.' : 'Belum ada jurus.' }}</p>
    </main>
</template>
