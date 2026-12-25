<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

const props = defineProps({
    conversations: { type: Array, required: true },
    currentId: { type: String, default: null },
});

const search = ref('');

const matches = computed(() => {
    const term = search.value.trim().toLowerCase();

    return term ? props.conversations.filter(({ title }) => title.toLowerCase().includes(term)) : props.conversations;
});
</script>

<template>
    <nav class="flex h-full flex-col gap-3 p-3" aria-label="Percakapan">
        <Link href="/" class="button button-primary text-center">+ Obrolan baru</Link>
        <input v-model="search" type="search" class="field" placeholder="Cari judul…" aria-label="Cari judul percakapan" />

        <ul class="min-h-0 flex-1 space-y-0.5 overflow-y-auto">
            <li v-for="conversation in matches" :key="conversation.id">
                <Link
                    :href="`/c/${conversation.id}`"
                    class="block truncate rounded-lg px-3 py-2 text-sm hover:bg-stone-200/70 dark:hover:bg-stone-800"
                    :class="{ 'bg-stone-200 font-medium dark:bg-stone-800': conversation.id === currentId }"
                    :aria-current="conversation.id === currentId ? 'page' : undefined"
                >
                    {{ conversation.title }}
                </Link>
            </li>
            <li v-if="matches.length === 0" class="px-3 py-2 text-sm text-stone-500">
                {{ search ? 'Tidak ada judul yang cocok.' : 'Belum ada percakapan.' }}
            </li>
        </ul>

        <Link href="/skills" class="button text-center">Jurus</Link>
        <Link href="/memories" class="button text-center">Ingatan</Link>
        <Link href="/settings" class="button text-center">Pengaturan</Link>
    </nav>
</template>
