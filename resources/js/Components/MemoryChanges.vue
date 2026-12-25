<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { explain } from '../lib/memory';

const props = defineProps({
    changes: { type: Array, required: true },
});

const items = computed(() => props.changes.map((change) => ({ change, ...explain(change) })));

const isBusy = ref(false);
const problem = ref('');

function run(name, change) {
    const options = {
        only: ['messages', 'problem'],
        preserveScroll: true,
        preserveState: true,
        onStart: () => (isBusy.value = true),
        onSuccess: ({ props: { problem: message } }) => (problem.value = message ?? ''),
        onFinish: () => (isBusy.value = false),
    };

    if (name === 'local') {
        router.patch(`/memories/${change.memory_id}`, { local_only: !change.local_only }, options);
    } else {
        router.post(`/memory-changes/${change.id}/${name}`, {}, options);
    }
}
</script>

<template>
    <ul class="space-y-1.5">
        <li
            v-for="{ change, label, text, note, actions } in items"
            :key="change.id"
            class="flex flex-wrap items-center gap-x-3 gap-y-2 rounded-lg border border-stone-200 px-3 py-2 text-sm dark:border-stone-800"
            :class="{ 'border-teal-600 dark:border-teal-600': change.status === 'proposed' }"
        >
            <p class="min-w-0 flex-1 basis-64 break-words">
                <span class="text-stone-500 dark:text-stone-400">{{ label }}</span>
                {{ text }}
                <span v-if="note" class="text-stone-500 dark:text-stone-400">({{ note }})</span>
            </p>
            <div v-if="actions.length" class="flex flex-wrap gap-2">
                <template v-for="action in actions" :key="action.name">
                    <Link v-if="action.name === 'open'" href="/memories" class="button">{{ action.label }}</Link>
                    <button v-else type="button" class="button" :disabled="isBusy" @click="run(action.name, change)">{{ action.label }}</button>
                </template>
            </div>
        </li>
        <li v-if="problem" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ problem }}</li>
    </ul>
</template>
