<script setup>
import { Head, Link, usePage } from '@inertiajs/vue3';
import AppFrame from './AppFrame.vue';
import AppIcon from './AppIcon.vue';

defineProps({
    title: { type: String, required: true },
    description: { type: String, default: '' },
});

const page = usePage();

const GROUPS = [
    [
        { href: '/panel', label: 'Ringkasan', icon: 'overview' },
        { href: '/panel/conversations', label: 'Percakapan', icon: 'chat' },
        { href: '/panel/files', label: 'File', icon: 'file' },
        { href: '/panel/history', label: 'Riwayat tindakan', icon: 'history' },
    ],
    [
        { href: '/memories', label: 'Ingatan', icon: 'memory' },
        { href: '/skills', label: 'Skill', icon: 'skill' },
        { href: '/tools', label: 'Alat', icon: 'tool' },
    ],
    [
        { href: '/settings', label: 'Model', icon: 'model' },
        { href: '/settings/computer', label: 'Folder dan PC', icon: 'folder' },
        { href: '/panel/backup', label: 'Cadangan', icon: 'backup' },
        { href: '/panel/updates', label: 'Pembaruan', icon: 'update' },
        { href: '/panel/account', label: 'Akun', icon: 'account' },
    ],
];

const isCurrent = (href) => page.url.split('?')[0] === href;
</script>

<template>
    <AppFrame>
        <template #sidebar="{ isCollapsed }">
            <nav class="flex-1 space-y-4 overflow-y-auto" aria-label="Panel kelola">
                <Link href="/" class="nav-item" :aria-label="isCollapsed ? 'Kembali ke obrolan' : undefined" :title="isCollapsed ? 'Kembali ke obrolan' : undefined">
                    <AppIcon name="back" /><span v-if="!isCollapsed">Kembali ke obrolan</span>
                </Link>
                <ul v-for="(group, index) in GROUPS" :key="index" class="space-y-px border-t border-stone-200 pt-4 dark:border-stone-800">
                    <li v-for="{ href, label, icon } in group" :key="href">
                        <Link
                            :href="href"
                            class="nav-item"
                            :class="{ 'bg-stone-200 font-medium dark:bg-stone-800': isCurrent(href) }"
                            :aria-current="isCurrent(href) ? 'page' : undefined"
                            :aria-label="isCollapsed ? label : undefined"
                            :title="isCollapsed ? label : undefined"
                        >
                            <AppIcon :name="icon" /><span v-if="!isCollapsed">{{ label }}</span>
                        </Link>
                    </li>
                </ul>
            </nav>
        </template>

        <template #default="{ openMenu }">
            <main class="relative flex-1 overflow-y-auto">
                <Head :title="title" />
                <div class="mx-auto max-w-4xl space-y-6 px-4 py-5 md:px-8 md:py-10">
                    <header class="flex flex-wrap items-start gap-x-3 gap-y-3">
                        <button type="button" class="icon-button md:hidden" aria-label="Buka menu" @click="openMenu"><AppIcon name="menu" /></button>
                        <div class="min-w-0 flex-1 basis-56">
                            <h1 class="font-serif text-3xl">{{ title }}</h1>
                            <p v-if="description" class="mt-1 text-sm text-stone-600 dark:text-stone-400">{{ description }}</p>
                        </div>
                        <slot name="actions" />
                    </header>

                    <p v-if="page.props.notice" class="rounded-lg border border-teal-300 bg-teal-50 p-3 text-sm text-teal-900 dark:border-teal-900 dark:bg-teal-950 dark:text-teal-200" role="status">{{ page.props.notice }}</p>
                    <p v-if="page.props.problem" class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">
                        {{ page.props.problem }}
                        <a v-if="page.props.problemUrl" :href="page.props.problemUrl" target="_blank" rel="noopener noreferrer" class="font-medium underline">Buka halaman tagihan</a>
                    </p>

                    <slot />
                </div>
            </main>
        </template>
    </AppFrame>
</template>
