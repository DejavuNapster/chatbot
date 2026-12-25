<script setup>
import { computed } from 'vue';
import { reveal } from '../lib/command';

const props = defineProps({
    text: { type: String, required: true },
});

const parts = computed(() => reveal(props.text));
</script>

<template>
    <span class="break-words whitespace-pre-wrap"
        ><template v-for="(part, index) in parts" :key="index"
            ><mark v-if="part.isCode" class="mx-0.5 rounded bg-red-600 px-1 text-white" title="Huruf yang tidak terlihat">{{ part.text }}</mark
            ><template v-else>{{ part.text }}</template></template
        ></span
    >
</template>
