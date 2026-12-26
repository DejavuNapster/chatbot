<script setup>
import AppIcon from './AppIcon.vue';
import DropMenu from './DropMenu.vue';

const isAutomatic = defineModel({ type: Boolean, required: true });

defineProps({ opens: { type: String, default: 'down' } });

const MODES = [
    { value: false, name: 'Manual', icon: 'hand', detail: 'Setiap perubahan file ditanyakan dulu.' },
    { value: true, name: 'Otomatis', icon: 'bolt', detail: 'Perubahan file yang bisa diurungkan langsung dijalankan. Hapus, lebih dari 20 perubahan, dan PowerShell tetap ditanyakan.' },
];
</script>

<template>
    <DropMenu
        :label="`Mode izin: ${MODES[Number(isAutomatic)].name}`"
        :opens="opens"
        :button-class="[
            'flex h-9 items-center gap-1.5 rounded-lg px-2 text-sm transition-colors hover:bg-stone-200/70 focus-visible:outline-2 focus-visible:outline-teal-600 dark:hover:bg-stone-800',
            isAutomatic ? 'text-amber-700 dark:text-amber-400' : 'text-stone-600 dark:text-stone-400',
        ]"
    >
        <template #button><AppIcon :name="MODES[Number(isAutomatic)].icon" /><span class="max-sm:hidden">{{ MODES[Number(isAutomatic)].name }}</span></template>
        <button
            v-for="mode in MODES"
            :key="mode.name"
            type="button"
            class="menu-item w-72! items-start! whitespace-normal!"
            role="menuitemradio"
            :aria-checked="mode.value === isAutomatic"
            @click="isAutomatic = mode.value"
        >
            <AppIcon :name="mode.icon" class="mt-0.5" />
            <span class="min-w-0 flex-1">
                <span class="block font-medium">{{ mode.name }}</span>
                <span class="block text-xs text-stone-500 dark:text-stone-400">{{ mode.detail }}</span>
            </span>
            <span v-if="mode.value === isAutomatic" class="text-teal-700 dark:text-teal-500" aria-hidden="true">✓</span>
        </button>
    </DropMenu>
</template>
