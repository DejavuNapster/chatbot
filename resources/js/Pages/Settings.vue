<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import ComputerAccess from '../Components/ComputerAccess.vue';
import ProviderCard from '../Components/ProviderCard.vue';
import ProviderForm from '../Components/ProviderForm.vue';

const props = defineProps({
    providers: { type: Array, required: true },
    drivers: { type: Array, required: true },
    folders: { type: Array, required: true },
    pcAccess: { type: String, required: true },
    commandAccess: { type: String, required: true },
});

const page = usePage();
const isAdding = ref(props.providers.length === 0);
</script>

<template>
    <main class="mx-auto max-w-4xl space-y-6 px-4 py-8">
        <Head title="Pengaturan" />

        <header class="flex flex-wrap items-center gap-3">
            <h1 class="flex-1 text-xl font-semibold whitespace-nowrap">Pengaturan</h1>
            <button v-if="!isAdding" type="button" class="button button-primary" @click="isAdding = true">Tambah provider</button>
            <Link href="/" class="button">Kembali ke obrolan</Link>
        </header>

        <p v-if="page.props.notice" class="rounded-lg border border-teal-300 bg-teal-50 p-3 text-sm text-teal-900 dark:border-teal-900 dark:bg-teal-950 dark:text-teal-200" role="status">
            {{ page.props.notice }}
        </p>
        <p v-if="page.props.problem" class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">
            {{ page.props.problem }}
            <a v-if="page.props.problemUrl" :href="page.props.problemUrl" target="_blank" rel="noopener noreferrer" class="font-medium underline">Buka halaman tagihan</a>
        </p>

        <section v-if="isAdding" class="rounded-xl border border-stone-200 bg-white p-5 dark:border-stone-800 dark:bg-stone-900">
            <ProviderForm :drivers="drivers" @saved="isAdding = false" @cancel="isAdding = false" />
        </section>

        <ProviderCard v-for="provider in providers" :key="provider.id" :provider="provider" :drivers="drivers" />

        <p class="text-sm text-stone-500">Pesan dan file dikirim ke penyedia model yang Anda pilih. Hanya model lokal yang membuat data tetap berada di PC ini.</p>

        <ComputerAccess :folders="folders" :pc-access="pcAccess" :command-access="commandAccess" />
    </main>
</template>
