<script setup>
import { ref, useId } from 'vue';
import AppIcon from './AppIcon.vue';

defineProps({
    label: { type: String, required: true },
    error: { type: String, default: '' },
    autocomplete: { type: String, required: true },
});

const value = defineModel({ type: String, required: true });
const id = useId();
const isShown = ref(false);
</script>

<template>
    <div class="space-y-1.5">
        <label :for="id" class="block text-sm font-medium">{{ label }}</label>
        <div class="relative">
            <input :id="id" v-model="value" :type="isShown ? 'text' : 'password'" class="field pr-11" :autocomplete="autocomplete" required :aria-invalid="error !== ''" :aria-describedby="error ? `${id}-masalah` : undefined" />
            <button type="button" class="icon-button absolute inset-y-0 right-1 my-auto" :aria-label="isShown ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi'" :aria-pressed="isShown" @click="isShown = !isShown"><AppIcon name="eye" :class="{ 'text-teal-700 dark:text-teal-500': isShown }" /></button>
        </div>
        <p v-if="error" :id="`${id}-masalah`" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ error }}</p>
    </div>
</template>
