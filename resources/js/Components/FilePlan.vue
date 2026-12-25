<script setup>
import { computed, ref } from 'vue';
import { post, RequestFailed } from '../lib/http';
import { groupItems, outcomeOf } from '../lib/plan';
import LoadingModal from './LoadingModal.vue';

const props = defineProps({
    plan: { type: Object, required: true },
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['decided', 'undone']);

const TITLES = {
    pending: 'Rencana perubahan file',
    running: 'Rencana sedang dijalankan…',
    applied: 'Rencana sudah dijalankan',
    declined: 'Rencana tidak dijalankan',
    cancelled: 'Rencana tidak dijalankan',
    undone: 'Rencana sudah diurungkan',
};

const RUNNING = { title: 'Menjalankan rencana', slowDetail: 'Memindahkan file besar ke drive lain bisa memakan waktu. Rencana tetap diselesaikan walaupun halaman ini ditutup.' };
const UNDOING = { title: 'Mengurungkan rencana', detail: 'File sedang dikembalikan ke keadaan semula.', slowDetail: RUNNING.slowDetail };

const DIFF = {
    add: { sign: '+', style: 'bg-teal-600/10 text-teal-900 dark:text-teal-200' },
    remove: { sign: '−', style: 'bg-red-600/10 text-red-900 dark:text-red-200' },
    same: { sign: ' ', style: '' },
    gap: { sign: '⋯', style: 'text-stone-500' },
};

const groups = computed(() => groupItems(props.plan.items));
const outcome = computed(() => outcomeOf(props.plan));
const isPending = computed(() => props.plan.status === 'pending');

const selectable = ({ entries }) => entries.filter(({ item }) => item.status === 'pending').map(({ item }) => item.id);
const chosen = ref(groups.value.flatMap(selectable));
const chosenIn = (group) => selectable(group).filter((id) => chosen.value.includes(id));

function toggleGroup(group) {
    const ids = selectable(group);
    const others = chosen.value.filter((id) => !ids.includes(id));

    chosen.value = chosenIn(group).length === ids.length ? others : [...others, ...ids];
}

const loading = ref(null);
const isSending = ref(false);
const problem = ref('');

async function send(action, body, modal, event) {
    isSending.value = true;
    loading.value = modal;
    problem.value = '';

    try {
        await post(`/file-plans/${props.plan.id}/${action}`, body);
    } catch (error) {
        problem.value = error instanceof RequestFailed ? error.message : 'Terjadi kesalahan. Muat ulang halaman untuk melihat hasilnya.';
    } finally {
        isSending.value = false;
        loading.value = null;
    }

    emit(event);
}

const run = () => send('run', { items: chosen.value }, { ...RUNNING, detail: `${chosen.value.length} perubahan sedang dikerjakan.` }, 'decided');
const decline = () => send('decline', {}, null, 'decided');
const undo = () => send('undo', {}, UNDOING, 'undone');
</script>

<template>
    <section class="overflow-hidden rounded-lg border border-stone-200 text-sm dark:border-stone-800" :class="{ 'border-teal-600 dark:border-teal-600': isPending }" :aria-label="TITLES[plan.status]">
        <header class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-2">
            <p class="min-w-0 flex-1 basis-48">
                <span class="font-medium" :class="{ 'animate-pulse': plan.status === 'running' }">{{ TITLES[plan.status] }}</span>
                <span v-if="outcome.summary" class="text-stone-500 dark:text-stone-400"> · {{ outcome.summary }}</span>
                <span v-else-if="isPending" class="text-stone-500 dark:text-stone-400"> · belum ada yang diubah</span>
            </p>
            <button v-if="outcome.canUndo" type="button" class="button" :disabled="busy || isSending" @click="undo">Urungkan</button>
        </header>

        <ul v-if="outcome.problems.length" class="max-h-48 space-y-1 overflow-y-auto border-t border-stone-200 px-3 py-2 text-amber-800 dark:border-stone-800 dark:text-amber-400">
            <li v-for="{ id, text } in outcome.problems" :key="id" class="break-words">{{ text }}</li>
        </ul>

        <component :is="isPending ? 'div' : 'details'" class="border-t border-stone-200 dark:border-stone-800">
            <summary v-if="!isPending" class="cursor-pointer px-3 py-2 text-stone-500 dark:text-stone-400">Lihat isi rencana</summary>
            <div class="max-h-96 space-y-4 overflow-y-auto px-3 py-3">
                <div v-for="group in groups" :key="group.title" :class="{ 'text-red-700 dark:text-red-400': group.isDeletion }">
                    <label class="flex items-start gap-2 font-medium">
                        <input
                            v-if="isPending && selectable(group).length > 1"
                            type="checkbox"
                            class="mt-0.5 size-4 shrink-0"
                            :checked="chosenIn(group).length === selectable(group).length"
                            :indeterminate.prop="chosenIn(group).length > 0 && chosenIn(group).length < selectable(group).length"
                            :disabled="busy || isSending"
                            @change="toggleGroup(group)"
                        />
                        <span class="min-w-0 break-words">{{ group.title }} ({{ group.entries.length }})</span>
                    </label>
                    <ul class="mt-1.5 space-y-1.5" :class="{ 'pl-6': isPending && selectable(group).length > 1 }">
                        <li v-for="{ item, label, detail } in group.entries" :key="item.id">
                            <label class="flex items-start gap-2" :class="{ 'text-stone-500 dark:text-stone-400': item.status === 'blocked' }">
                                <input
                                    v-if="isPending"
                                    v-model="chosen"
                                    type="checkbox"
                                    class="mt-0.5 size-4 shrink-0"
                                    :value="item.id"
                                    :disabled="busy || isSending || item.status === 'blocked'"
                                />
                                <span class="min-w-0 break-words">
                                    {{ label }}
                                    <span v-if="detail" class="opacity-75">({{ detail }})</span>
                                    <span v-if="isPending && item.note" class="text-amber-800 dark:text-amber-400"> {{ item.note }}</span>
                                </span>
                            </label>
                            <div v-if="item.diff" class="mt-1.5 max-h-72 overflow-y-auto rounded border border-stone-200 py-1 font-mono text-xs dark:border-stone-800">
                                <p v-for="(line, index) in item.diff" :key="index" class="flex gap-2 px-2 py-0.5" :class="DIFF[line.type].style">
                                    <span class="shrink-0 select-none">{{ DIFF[line.type].sign }}</span>
                                    <span class="min-w-0 break-words whitespace-pre-wrap">{{ line.text }}</span>
                                </p>
                            </div>
                        </li>
                    </ul>
                </div>
            </div>
        </component>

        <footer v-if="isPending" class="flex flex-wrap gap-2 border-t border-stone-200 px-3 py-2 dark:border-stone-800">
            <button type="button" class="button button-primary" :disabled="busy || isSending || chosen.length === 0" @click="run">Jalankan ({{ chosen.length }})</button>
            <button type="button" class="button" :disabled="busy || isSending" @click="decline">Jangan</button>
        </footer>
        <p v-if="problem" class="border-t border-stone-200 px-3 py-2 text-red-700 dark:border-stone-800 dark:text-red-400" role="alert">{{ problem }}</p>

        <LoadingModal v-if="loading" v-bind="loading" />
    </section>
</template>
