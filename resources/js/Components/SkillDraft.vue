<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import DiffLines from './DiffLines.vue';
import RevealedText from './RevealedText.vue';
import SkillForm from './SkillForm.vue';

const props = defineProps({
    draft: { type: Object, required: true },
});

const isChange = computed(() => props.draft.changes !== null);
const isProposed = computed(() => props.draft.status === 'proposed');

const title = computed(
    () =>
        ({
            proposed: isChange.value ? 'Usulan perubahan jurus' : 'Draf jurus',
            saved: isChange.value ? 'Perubahan jurus disimpan' : 'Jurus disimpan',
            discarded: isChange.value ? 'Usulan perubahan dibuang' : 'Draf jurus dibuang',
        })[props.draft.status],
);

const { name, when_to_use, steps, local_only } = props.draft;
const form = useForm({ name, when_to_use, steps, local_only });
const isEditing = ref(false);
const isDiscarding = ref(false);
const problem = ref('');

const options = {
    only: ['messages', 'skills', 'problem'],
    preserveScroll: true,
    preserveState: true,
    onSuccess: ({ props: { problem: message } }) => (problem.value = message ?? ''),
};

function save() {
    form.post(`/skill-drafts/${props.draft.id}/save`, { ...options, onError: () => (isEditing.value = true) });
}

function discard() {
    router.post(`/skill-drafts/${props.draft.id}/discard`, {}, { ...options, onStart: () => (isDiscarding.value = true), onFinish: () => (isDiscarding.value = false) });
}

function cancelEditing() {
    form.reset();
    form.clearErrors();
    isEditing.value = false;
}
</script>

<template>
    <section class="overflow-hidden rounded-lg border border-stone-200 text-sm dark:border-stone-800" :class="{ 'border-teal-600 dark:border-teal-600': isProposed }" :aria-label="title">
        <header class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-2">
            <p class="min-w-0 flex-1 basis-48 break-words">
                <span class="font-medium">{{ title }}</span>
                <span class="text-stone-500 dark:text-stone-400"> · {{ isProposed ? 'belum disimpan' : draft.name }}</span>
            </p>
            <Link v-if="draft.status === 'saved'" href="/skills" class="button">Buka Jurus</Link>
        </header>

        <div v-if="isProposed && isEditing" class="border-t border-stone-200 p-3 dark:border-stone-800">
            <SkillForm :form="form" can-cancel @submit="save" @cancel="cancelEditing" />
        </div>
        <component :is="isProposed ? 'div' : 'details'" v-else class="border-t border-stone-200 dark:border-stone-800">
            <summary v-if="!isProposed" class="cursor-pointer px-3 py-2 text-stone-500 dark:text-stone-400">Lihat isinya</summary>
            <div class="space-y-2 px-3 py-3">
                <p class="text-base font-medium"><RevealedText :text="draft.name" /></p>
                <DiffLines v-if="draft.changes?.when_to_use.length" v-slot="{ text }" :lines="draft.changes.when_to_use"><RevealedText :text="text" /></DiffLines>
                <p v-else class="text-stone-500 dark:text-stone-400">Dipakai: <RevealedText :text="draft.when_to_use" /></p>
                <DiffLines v-if="draft.changes?.steps.length" v-slot="{ text }" :lines="draft.changes.steps"><RevealedText :text="text" /></DiffLines>
                <p v-else><RevealedText :text="draft.steps" /></p>
            </div>
        </component>

        <template v-if="isProposed">
            <p v-if="draft.read.length" class="border-t border-stone-200 px-3 py-2 break-words text-amber-800 dark:border-stone-800 dark:text-amber-400">
                Sebelum menyusun draf ini, model membaca: {{ draft.read.join(', ') }}. Pastikan langkahnya memang yang Anda inginkan.
            </p>
            <footer v-if="!isEditing" class="flex flex-wrap items-center gap-2 border-t border-stone-200 px-3 py-2 dark:border-stone-800">
                <button type="button" class="button button-primary" :disabled="form.processing || isDiscarding" @click="save">Simpan</button>
                <button type="button" class="button" :disabled="form.processing || isDiscarding" @click="isEditing = true">Ubah</button>
                <button type="button" class="button" :disabled="form.processing || isDiscarding" @click="discard">Buang</button>
                <label class="ml-auto flex items-center gap-2">
                    <input v-model="form.local_only" type="checkbox" />
                    Hanya model lokal
                </label>
            </footer>
        </template>
        <p v-if="problem" class="border-t border-stone-200 px-3 py-2 text-red-700 dark:border-stone-800 dark:text-red-400" role="alert">{{ problem }}</p>
    </section>
</template>
