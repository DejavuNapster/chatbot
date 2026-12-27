<script setup>
import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, ref } from 'vue';
import { useStoredFlag } from '../composables/useStoredFlag';
import AppIcon from './AppIcon.vue';
import AppMark from './AppMark.vue';
import UpdateNotice from './UpdateNotice.vue';
import UserMenu from './UserMenu.vue';

/** Bilah samping dan isi halaman, dipakai obrolan dan panel. Di layar kecil, bilahnya menjadi laci. */
const isCollapsed = useStoredFlag('sidebar-collapsed');
const isDrawerOpen = ref(false);

onBeforeUnmount(router.on('navigate', () => (isDrawerOpen.value = false)));
</script>

<template>
    <div class="flex h-dvh" @keydown.esc="isDrawerOpen = false">
        <div v-if="isDrawerOpen" class="fixed inset-0 z-10 bg-black/40 md:hidden" @click="isDrawerOpen = false" />
        <aside
            class="fixed inset-y-0 left-0 z-20 flex w-72 shrink-0 flex-col gap-2 border-r border-stone-200 bg-stone-100 p-2 md:static md:flex dark:border-stone-800 dark:bg-stone-900"
            :class="[{ 'max-md:hidden': !isDrawerOpen }, isCollapsed ? 'md:w-13' : 'md:w-68']"
        >
            <div class="flex h-9 items-center gap-2 px-1">
                <span class="flex flex-1 items-center gap-2" :class="{ 'md:hidden': isCollapsed }"><AppMark class="size-6" /><span class="font-semibold">Chatbot</span></span>
                <button type="button" class="icon-button max-md:hidden" :class="{ '-ml-1': isCollapsed }" :aria-label="isCollapsed ? 'Buka bilah samping' : 'Lipat bilah samping'" :aria-expanded="!isCollapsed" @click="isCollapsed = !isCollapsed">
                    <AppIcon name="sidebar" />
                </button>
                <button type="button" class="icon-button md:hidden" aria-label="Tutup menu" @click="isDrawerOpen = false"><AppIcon name="close" /></button>
            </div>
            <div class="flex min-h-0 flex-1 flex-col"><slot name="sidebar" :is-collapsed="isCollapsed && !isDrawerOpen" /></div>
            <UpdateNotice :is-collapsed="isCollapsed && !isDrawerOpen" />
            <UserMenu :is-collapsed="isCollapsed && !isDrawerOpen" />
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <slot :open-menu="() => (isDrawerOpen = true)" />
        </div>
    </div>
</template>
