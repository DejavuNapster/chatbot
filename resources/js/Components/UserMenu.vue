<script setup>
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppIcon from './AppIcon.vue';
import DropMenu from './DropMenu.vue';

defineProps({ isCollapsed: { type: Boolean, default: false } });

const name = computed(() => usePage().props.user.name);
</script>

<template>
    <DropMenu label="Menu akun" opens="up" button-class="flex w-full items-center gap-2.5 rounded-lg p-1.5 text-left text-sm hover:bg-stone-200/70 dark:hover:bg-stone-800">
        <template #button>
            <span class="grid size-7 shrink-0 place-items-center rounded-full bg-stone-700 text-xs font-semibold text-white uppercase dark:bg-stone-300 dark:text-stone-900" aria-hidden="true">{{ [...name][0] }}</span>
            <span v-if="!isCollapsed" class="min-w-0 flex-1 truncate font-medium">{{ name }}</span>
        </template>
        <Link href="/panel" class="menu-item" role="menuitem"><AppIcon name="overview" />Panel kelola</Link>
        <Link href="/panel/account" class="menu-item" role="menuitem"><AppIcon name="account" />Akun</Link>
        <Link href="/logout" method="post" as="button" class="menu-item" role="menuitem"><AppIcon name="logout" />Keluar</Link>
    </DropMenu>
</template>
