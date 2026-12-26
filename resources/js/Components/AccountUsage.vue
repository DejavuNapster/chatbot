<script setup>
import { onMounted, ref } from 'vue';
import { describeUsage } from '../lib/connect';
import { get } from '../lib/http';

const props = defineProps({ driver: { type: String, required: true } });

const usage = ref('Memeriksa sisa kuota…');

onMounted(async () => {
    try {
        usage.value = describeUsage((await get(`/settings/accounts/${props.driver}/usage`)).usage);
    } catch (error) {
        usage.value = error.message;
    }
});
</script>

<template>
    <p class="text-sm text-stone-500 dark:text-stone-400" role="status">{{ usage }}</p>
</template>
