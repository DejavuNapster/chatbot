<script setup>
import { computed } from 'vue';

const props = defineProps({ models: { type: Array, required: true } });
const selected = defineModel({ type: Number, default: null });

const groups = computed(() => Object.entries(Object.groupBy(props.models, ({ provider }) => provider)));
</script>

<template>
    <select v-model="selected" class="field w-auto max-w-64" aria-label="Model">
        <optgroup v-for="[provider, models] in groups" :key="provider" :label="provider">
            <option v-for="model in models" :key="model.id" :value="model.id">{{ model.name }}</option>
        </optgroup>
    </select>
</template>
