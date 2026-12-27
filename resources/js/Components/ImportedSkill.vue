<script setup>
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import { sameSkill } from '../lib/tools';
import RevealedText from './RevealedText.vue';
import SkillForm from './SkillForm.vue';

const props = defineProps({
    skill: { type: Object, required: true },
    /** Skill yang sudah tersimpan. */
    skills: { type: Array, required: true },
});

/** Isinya nama skill yang disimpan, atau kosong kalau dilewati. */
const emit = defineEmits(['done']);

const { notes, ...content } = props.skill;
const form = useForm({ ...content, local_only: sameSkill(content.name, props.skills)?.local_only ?? false });

const existing = computed(() => sameSkill(form.name, props.skills));
const fileProblem = computed(() => Object.entries(form.errors).find(([field]) => field.startsWith('files'))?.[1]);

function save() {
    const options = { preserveScroll: true, onSuccess: () => emit('done', form.name) };

    if (existing.value) {
        form.patch(`/skills/${existing.value.id}`, options);
    } else {
        form.post('/skills', options);
    }
}
</script>

<template>
    <li class="space-y-3 rounded-xl border border-stone-200 p-4 dark:border-stone-800">
        <p v-if="existing" class="text-sm text-amber-800 dark:text-amber-400">Skill “{{ existing.name }}” sudah ada. Menyimpan akan mengganti isi dan berkasnya.</p>
        <SkillForm :form="form" :submit-label="existing ? 'Ganti skill yang ada' : 'Simpan'" can-cancel cancel-label="Lewati" @submit="save" @cancel="emit('done', '')" />
        <ul v-if="notes.length" class="space-y-1 text-sm break-words text-stone-600 dark:text-stone-400">
            <li v-for="note in notes" :key="note"><RevealedText :text="note" /></li>
        </ul>
        <div v-if="form.files.length" class="space-y-1 text-sm">
            <p class="font-medium">{{ form.files.length }} berkas pendukung</p>
            <details v-for="file in form.files" :key="file.path">
                <summary class="cursor-pointer break-words text-stone-600 dark:text-stone-400"><RevealedText :text="file.path" /></summary>
                <pre class="mt-1 max-h-80 overflow-y-auto rounded-lg bg-stone-100 px-3 py-2 font-mono text-xs dark:bg-stone-800" tabindex="0" :aria-label="`Isi ${file.path}`"><RevealedText :text="file.content || '(kosong)'" /></pre>
            </details>
        </div>
        <p v-if="fileProblem" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ fileProblem }}</p>
    </li>
</template>
