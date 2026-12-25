<script setup>
import { Link, router, useForm } from '@inertiajs/vue3';
import { ref } from 'vue';

const props = defineProps({
    memory: { type: Object, required: true },
    maxLength: { type: Number, required: true },
});

const form = useForm({ text: '' });
const mode = ref('view');

function startEditing() {
    form.clearErrors();
    form.text = props.memory.text;
    mode.value = 'edit';
}

function save() {
    form.patch(`/memories/${props.memory.id}`, { preserveScroll: true, onSuccess: () => (mode.value = 'view') });
}

function setLocalOnly(event) {
    router.patch(`/memories/${props.memory.id}`, { local_only: event.target.checked }, { preserveScroll: true });
}

function destroy() {
    router.delete(`/memories/${props.memory.id}`, { preserveScroll: true });
}
</script>

<template>
    <li class="space-y-2 px-4 py-3">
        <form v-if="mode === 'edit'" class="flex flex-wrap gap-2" @submit.prevent="save">
            <input v-model="form.text" class="field flex-1 basis-64" :maxlength="maxLength" required aria-label="Isi ingatan" @keydown.esc="mode = 'view'" />
            <button class="button button-primary" :disabled="form.processing">Simpan</button>
            <button type="button" class="button" @click="mode = 'view'">Batal</button>
            <p v-if="form.errors.text" class="w-full text-sm text-red-700 dark:text-red-400" role="alert">{{ form.errors.text }}</p>
        </form>
        <p v-else class="break-words">{{ memory.text }}</p>

        <div class="flex flex-wrap items-center gap-x-4 gap-y-2 text-sm">
            <label class="flex items-center gap-2">
                <input type="checkbox" :checked="memory.local_only" @change="setLocalOnly" />
                Hanya model lokal
            </label>
            <p class="min-w-0 flex-1 basis-40 truncate text-stone-500 dark:text-stone-400">
                <Link v-if="memory.conversation" :href="`/c/${memory.conversation.id}`" class="underline">{{ memory.conversation.title }}</Link>
            </p>
            <div v-if="mode === 'delete'" class="flex flex-wrap items-center gap-2">
                <span>Hapus ingatan ini?</span>
                <button type="button" class="button text-red-700 dark:text-red-400" @click="destroy">Ya, hapus</button>
                <button type="button" class="button" @click="mode = 'view'">Batal</button>
            </div>
            <div v-else-if="mode === 'view'" class="flex gap-2">
                <button type="button" class="button" @click="startEditing">Ubah</button>
                <button type="button" class="button" @click="mode = 'delete'">Hapus</button>
            </div>
        </div>
    </li>
</template>
