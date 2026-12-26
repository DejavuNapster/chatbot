<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import AccountUsage from '../../Components/AccountUsage.vue';
import AnswersPerDay from '../../Components/AnswersPerDay.vue';
import AnswersPerModel from '../../Components/AnswersPerModel.vue';
import PanelLayout from '../../Components/PanelLayout.vue';
import { ACCOUNTS } from '../../lib/connect';
import { formatSize } from '../../lib/plan';

const props = defineProps({
    counts: { type: Object, required: true },
    storage: { type: Object, required: true },
    days: { type: Array, required: true },
    models: { type: Array, required: true },
    accounts: { type: Array, required: true },
});

const tiles = computed(() => [
    { label: 'Percakapan', value: props.counts.conversations.toLocaleString('id-ID'), href: '/panel/conversations' },
    { label: 'Ingatan', value: props.counts.memories.toLocaleString('id-ID'), href: '/memories' },
    { label: 'Skill', value: props.counts.skills.toLocaleString('id-ID'), href: '/skills' },
    { label: 'Penyimpanan', value: formatSize(props.storage.uploads + props.storage.database), href: '/panel/files' },
]);
</script>

<template>
    <PanelLayout title="Ringkasan" description="Pemakaian Chatbot di PC ini. Jawaban dari percakapan yang sudah dihapus tidak ikut dihitung.">
        <ul class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <li v-for="{ label, value, href } in tiles" :key="label">
                <Link :href="href" class="block rounded-xl border border-stone-200 bg-white p-4 hover:border-stone-400 dark:border-stone-800 dark:bg-stone-900 dark:hover:border-stone-600">
                    <span class="block text-sm text-stone-600 dark:text-stone-400">{{ label }}</span>
                    <span class="mt-1 block text-2xl font-semibold">{{ value }}</span>
                </Link>
            </li>
        </ul>

        <AnswersPerDay :days="days" />

        <div class="grid items-start gap-6 lg:grid-cols-2">
            <AnswersPerModel :models="models" />
            <section v-if="accounts.length" class="panel-card" aria-labelledby="judul-langganan">
                <h2 id="judul-langganan" class="font-semibold">Langganan</h2>
                <ul class="space-y-3">
                    <li v-for="{ driver, name } in accounts" :key="driver">
                        <p class="text-sm font-medium">{{ name }}</p>
                        <AccountUsage v-if="ACCOUNTS[driver].reportsUsage" :driver="driver" />
                        <p v-else class="text-sm text-stone-500 dark:text-stone-400">Programnya tidak melaporkan sisa kuota.</p>
                    </li>
                </ul>
            </section>
        </div>
    </PanelLayout>
</template>
