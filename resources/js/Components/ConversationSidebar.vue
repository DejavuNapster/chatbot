<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { matches } from '../lib/search';
import AppIcon from './AppIcon.vue';

const props = defineProps({
    conversations: { type: Array, required: true },
    currentId: { type: String, default: null },
    isCollapsed: { type: Boolean, default: false },
});

const search = ref('');
const shown = computed(() => props.conversations.filter(({ title }) => matches(search.value, title)));
</script>

<template>
    <nav class="flex min-h-0 flex-1 flex-col gap-2" aria-label="Percakapan">
        <Link href="/" class="nav-item font-medium" :aria-label="isCollapsed ? 'Obrolan baru' : undefined" :title="isCollapsed ? 'Obrolan baru' : undefined">
            <span class="-m-0.5 grid size-6 shrink-0 place-items-center rounded-full bg-teal-700 text-white dark:bg-teal-600"><AppIcon name="plus" class="size-4!" /></span>
            <span v-if="!isCollapsed">Obrolan baru</span>
        </Link>

        <template v-if="!isCollapsed">
            <label class="flex items-center gap-2.5 rounded-lg px-2 text-stone-500 focus-within:bg-white focus-within:outline-2 focus-within:outline-teal-600 hover:bg-stone-200/70 focus-within:hover:bg-white dark:text-stone-400 dark:focus-within:bg-stone-950 dark:hover:bg-stone-800 dark:focus-within:hover:bg-stone-950">
                <AppIcon name="search" />
                <input v-model="search" type="search" class="w-full bg-transparent py-1.5 text-sm text-stone-900 outline-none placeholder:text-stone-500 dark:text-stone-100 dark:placeholder:text-stone-400" placeholder="Cari judul" aria-label="Cari judul percakapan" />
            </label>

            <p class="px-2 pt-2 text-xs font-medium text-stone-500 dark:text-stone-400">Terbaru</p>
            <ul class="-mr-2 min-h-0 flex-1 space-y-px overflow-y-auto pr-2">
                <li v-for="conversation in shown" :key="conversation.id">
                    <Link
                        :href="`/c/${conversation.id}`"
                        class="block truncate rounded-lg px-2 py-1.5 text-sm hover:bg-stone-200/70 dark:hover:bg-stone-800"
                        :class="{ 'bg-stone-200 dark:bg-stone-800': conversation.id === currentId }"
                        :aria-current="conversation.id === currentId ? 'page' : undefined"
                    >
                        {{ conversation.title }}
                    </Link>
                </li>
                <li v-if="shown.length === 0" class="px-2 py-1.5 text-sm text-stone-500 dark:text-stone-400">{{ search ? 'Tidak ada judul yang cocok.' : 'Belum ada percakapan.' }}</li>
            </ul>
        </template>
    </nav>
</template>
