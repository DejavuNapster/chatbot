<script setup>
defineProps({ name: { type: String, required: true } });

const PATHS = {
    menu: 'M3.5 6h13M3.5 10h13M3.5 14h13',
    sidebar: 'M4.5 3.5h11a1.5 1.5 0 0 1 1.5 1.5v10a1.5 1.5 0 0 1-1.5 1.5h-11A1.5 1.5 0 0 1 3 15V5a1.5 1.5 0 0 1 1.5-1.5ZM8 3.5v13',
    plus: 'M10 4v12M4 10h12',
    search: 'M9 14.5a5.5 5.5 0 1 0 0-11 5.5 5.5 0 0 0 0 11ZM13 13l3.5 3.5',
    send: 'M10 16V4.5M5 9l5-5 5 5',
    chevron: 'm6 8 4 4 4-4',
    close: 'm5 5 10 10M15 5 5 15',
    back: 'M16 10H4.5M9 5l-5 5 5 5',
    logout: 'M8 3.5H5A1.5 1.5 0 0 0 3.5 5v10A1.5 1.5 0 0 0 5 16.5h3M12.5 6.5 16 10l-3.5 3.5M16 10H8',
    copy: 'M8 7h7.5A1.5 1.5 0 0 1 17 8.5V16a1.5 1.5 0 0 1-1.5 1.5H8A1.5 1.5 0 0 1 6.5 16V8.5A1.5 1.5 0 0 1 8 7ZM3.5 13A1.5 1.5 0 0 1 3 12V4.5A1.5 1.5 0 0 1 4.5 3H12a1.5 1.5 0 0 1 1 .5',
    check: 'm4 10.5 4 4 8-9',
    edit: 'm12.5 4.5 3 3L7 16l-3.5.5L4 13l8.5-8.5Z',
    trash: 'M3.5 5.5h13M8 5.5v-2h4v2M5.5 5.5l.7 11h7.6l.7-11M8.5 8.5v5M11.5 8.5v5',
    overview: 'M4 16.5V10M8 16.5v-13M12 16.5V7M16 16.5v-4',
    chat: 'M4 4h12a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1H9l-4 3v-3H4a1 1 0 0 1-1-1V5a1 1 0 0 1 1-1Z',
    file: 'M5.5 2.5h6l3.5 3.5v11a.5.5 0 0 1-.5.5h-9a.5.5 0 0 1-.5-.5V3a.5.5 0 0 1 .5-.5ZM11.5 2.5V6H15',
    history: 'M3.5 10a6.5 6.5 0 1 0 2-4.7L3.5 7M3.5 3.5V7H7M10 6.5V10l2.5 2',
    memory: 'M5.5 3h9a.5.5 0 0 1 .5.5v13.5l-5-3.5L5 17V3.5a.5.5 0 0 1 .5-.5Z',
    skill: 'm11 2.5-6.5 9H10l-1 6 6.5-9H10l1-6Z',
    tool: 'M7 2.5v4M13 2.5v4M4.5 6.5h11V9a5.5 5.5 0 0 1-11 0V6.5ZM10 14.5v3',
    model: 'M6 6h8v8H6zM8 3v3M12 3v3M8 14v3M12 14v3M3 8h3M3 12h3M14 8h3M14 12h3',
    folder: 'M3 5.5A1 1 0 0 1 4 4.5h4l1.5 2H16a1 1 0 0 1 1 1V15a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1Z',
    backup: 'M3.5 3.5h13v4h-13zM4.5 7.5v9h11v-9M8 10.5h4',
    update: 'M10 3.5v8.5M6.5 8.5 10 12l3.5-3.5M4 16.5h12',
    account: 'M10 10a3.25 3.25 0 1 0 0-6.5 3.25 3.25 0 0 0 0 6.5ZM3.5 17c.5-3 3-4.5 6.5-4.5s6 1.5 6.5 4.5',
    eye: 'M2.5 10S5 5 10 5s7.5 5 7.5 5-2.5 5-7.5 5-7.5-5-7.5-5ZM10 12a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z',
    hand: 'M6.5 10.5V5.25a1.25 1.25 0 0 1 2.5 0V9M9 9V3.75a1.25 1.25 0 0 1 2.5 0V9M11.5 9V4.75a1.25 1.25 0 0 1 2.5 0V11c0 3.5-1.75 6-4.75 6-2.25 0-3.5-1-4.5-3l-1.5-3a1.2 1.2 0 0 1 2.1-1.2l1.15 1.7',
    bolt: 'm3.5 5 5.5 5-5.5 5V5ZM10.5 5l5.5 5-5.5 5V5Z',
};
</script>

<template>
    <svg class="size-5 shrink-0" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="1.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path :d="PATHS[name]" /></svg>
</template>
