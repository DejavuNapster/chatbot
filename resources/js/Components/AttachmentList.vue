<script setup>
defineProps({ attachments: { type: Array, required: true } });
</script>

<template>
    <ul v-if="attachments.length" class="flex flex-wrap gap-2">
        <li v-for="(file, index) in attachments" :key="file.id ?? index">
            <p v-if="file.kind === 'missing'" class="max-w-56 truncate rounded-lg border border-dashed border-stone-300 px-3 py-2 text-sm text-stone-500 dark:border-stone-700 dark:text-stone-400">{{ file.name }} · sudah dihapus</p>
            <a v-else :href="file.url" target="_blank" rel="noopener" class="block rounded-lg border border-stone-300 text-sm dark:border-stone-700">
                <img v-if="file.kind === 'image'" :src="file.url" :alt="file.name" class="h-28 max-w-56 rounded-lg object-cover" />
                <span v-else class="block max-w-56 truncate px-3 py-2">{{ file.name }}</span>
            </a>
            <p v-if="file.is_truncated" class="mt-1 max-w-56 text-xs text-amber-700 dark:text-amber-400">Terlalu panjang, hanya bagian awal yang dibaca.</p>
        </li>
    </ul>
</template>
