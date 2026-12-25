<script setup>
import { Link } from '@inertiajs/vue3';

defineProps({ page: { type: Object, required: true } });
</script>

<template>
    <nav v-if="page.last_page > 1" class="flex items-center gap-3 text-sm" aria-label="Halaman">
        <Link v-if="page.prev_page_url" :href="page.prev_page_url" class="button">Sebelumnya</Link>
        <span class="text-stone-600 dark:text-stone-400">Halaman {{ page.current_page }} dari {{ page.last_page }}</span>
        <Link v-if="page.next_page_url" :href="page.next_page_url" class="button">Berikutnya</Link>
    </nav>
</template>
