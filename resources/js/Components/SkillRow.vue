<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';
import RevealedText from './RevealedText.vue';
import SkillForm from './SkillForm.vue';

const props = defineProps({
    skill: { type: Object, required: true },
});

const form = useForm({ name: '', when_to_use: '', steps: '', local_only: false });
const mode = ref('view');

function startEditing() {
    const { name, when_to_use, steps, local_only } = props.skill;
    form.clearErrors();
    Object.assign(form, { name, when_to_use, steps, local_only });
    mode.value = 'edit';
}

function save() {
    form.patch(`/skills/${props.skill.id}`, { preserveScroll: true, onSuccess: () => (mode.value = 'view') });
}

function setLocalOnly(event) {
    router.patch(`/skills/${props.skill.id}`, { local_only: event.target.checked }, { preserveScroll: true });
}

function destroy() {
    router.delete(`/skills/${props.skill.id}`, { preserveScroll: true });
}
</script>

<template>
    <li class="space-y-3 px-4 py-3">
        <SkillForm v-if="mode === 'edit'" :form="form" can-cancel @submit="save" @cancel="mode = 'view'" />
        <template v-else>
            <div>
                <h2 class="font-medium break-words"><RevealedText :text="skill.name" /></h2>
                <p class="text-sm text-stone-500 dark:text-stone-400">Dipakai: <RevealedText :text="skill.when_to_use" /></p>
            </div>
            <details class="text-sm">
                <summary class="cursor-pointer text-stone-500 dark:text-stone-400">Lihat langkahnya</summary>
                <p class="mt-2"><RevealedText :text="skill.steps" /></p>
                <p v-if="skill.files.length" class="mt-2 break-words text-stone-500 dark:text-stone-400">
                    Berkas pendukung:
                    <template v-for="(file, index) in skill.files" :key="file.id"
                        ><template v-if="index">, </template><a :href="`/skills/${skill.id}/files/${file.id}`" target="_blank" rel="noopener" class="underline"><RevealedText :text="file.path" /></a
                    ></template>
                </p>
            </details>

            <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
                <label class="flex items-center gap-2">
                    <input type="checkbox" :checked="skill.local_only" @change="setLocalOnly" />
                    Hanya model lokal
                </label>
                <p class="min-w-0 flex-1 basis-40 truncate text-stone-500 dark:text-stone-400">
                    <Link v-if="skill.conversation" :href="`/c/${skill.conversation.id}`" class="underline">{{ skill.conversation.title }}</Link>
                </p>
                <div v-if="mode === 'delete'" class="flex flex-wrap items-center gap-2">
                    <span>Hapus skill ini?</span>
                    <button type="button" class="button text-red-700 dark:text-red-400" @click="destroy">Ya, hapus</button>
                    <button type="button" class="button" @click="mode = 'view'">Batal</button>
                </div>
                <div v-else class="flex gap-2">
                    <button type="button" class="button" @click="startEditing">Ubah</button>
                    <button type="button" class="button" @click="mode = 'delete'">Hapus</button>
                </div>
            </div>
        </template>
    </li>
</template>
