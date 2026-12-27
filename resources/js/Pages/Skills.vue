<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import PanelLayout from '../Components/PanelLayout.vue';
import SkillForm from '../Components/SkillForm.vue';
import SkillImport from '../Components/SkillImport.vue';
import SkillRow from '../Components/SkillRow.vue';
import { matches } from '../lib/search';

const props = defineProps({
    skills: { type: Array, required: true },
    limit: { type: Number, required: true },
});

const form = useForm({ name: '', when_to_use: '', steps: '', local_only: false });
/** Yang sedang ditambahkan: '', 'manual', atau 'import'. */
const adding = ref('');
const search = ref('');

const shown = computed(() => props.skills.filter(({ name, when_to_use }) => matches(search.value, name, when_to_use)));

function add() {
    form.post('/skills', {
        preserveScroll: true,
        onSuccess: () => {
            form.reset();
            adding.value = '';
        },
    });
}
</script>

<template>
    <PanelLayout title="Skill" description="Cara kerja yang Anda ajarkan sekali, lalu bisa dipakai lagi dengan model apa pun.">
        <div class="space-y-2 text-sm text-stone-600 dark:text-stone-400">
            <p>
                Setelah sebuah tugas selesai di obrolan, tulis “jadikan ini skill”. Untuk memakainya, ketik <kbd class="font-mono">/</kbd> di kolom pesan
                atau minta seperti biasa.
            </p>
            <p>Skill tidak menambah izin: perubahan file dan perintah tetap menunggu persetujuan Anda. Skill bertanda “Hanya model lokal” tidak pernah dikirim ke model online.</p>
        </div>

        <div class="rounded-xl border border-stone-200 bg-white p-4 dark:border-stone-800 dark:bg-stone-900">
            <SkillForm v-if="adding === 'manual'" :form="form" can-cancel @submit="add" @cancel="adding = ''" />
            <SkillImport v-else-if="adding === 'import'" :skills="skills" @close="adding = ''" />
            <div v-else class="flex flex-wrap gap-2">
                <button type="button" class="button button-primary" @click="adding = 'manual'">Tulis skill baru</button>
                <button type="button" class="button" @click="adding = 'import'">Impor skill</button>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <input v-model="search" type="search" class="field flex-1 basis-64" placeholder="Cari skill…" aria-label="Cari skill" />
            <p class="text-sm text-stone-500 dark:text-stone-400">{{ skills.length }} dari {{ limit }} skill</p>
        </div>

        <ul v-if="shown.length" class="divide-y divide-stone-200 rounded-xl border border-stone-200 bg-white dark:divide-stone-800 dark:border-stone-800 dark:bg-stone-900">
            <SkillRow v-for="skill in shown" :key="skill.id" :skill="skill" />
        </ul>
        <p v-else class="py-10 text-center text-stone-500">{{ skills.length ? 'Tidak ada skill yang cocok.' : 'Belum ada skill.' }}</p>
    </PanelLayout>
</template>
