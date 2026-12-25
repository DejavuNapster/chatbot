<script setup>
import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, ref, watch } from 'vue';

const props = defineProps({
    href: { type: String, required: true },
    value: { type: String, required: true },
    label: { type: String, required: true },
});

const text = ref(props.value);
let timer = null;

watch(text, (search) => {
    clearTimeout(timer);
    timer = setTimeout(() => router.get(props.href, search.trim() ? { search } : {}, { preserveState: true, preserveScroll: true, replace: true }), 300);
});

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <input v-model="text" type="search" class="field" :placeholder="`${label}…`" :aria-label="label" maxlength="100" />
</template>
