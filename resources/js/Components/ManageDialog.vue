<script setup>
import { router } from '@inertiajs/vue3';
import { onMounted, ref, useId, useTemplateRef, watch } from 'vue';
import AppIcon from './AppIcon.vue';
import BrowserAccess from './BrowserAccess.vue';
import ComputerAccess from './ComputerAccess.vue';
import DesktopAccess from './DesktopAccess.vue';
import SkillRow from './SkillRow.vue';
import ToolServerCard from './ToolServerCard.vue';

const props = defineProps({
    /** 'installed' untuk skill dan alat, atau 'computer' untuk izin PC. Sama dengan nama data halamannya. */
    section: { type: String, required: true },
    data: { type: Object, default: null },
});

defineEmits(['close']);

const id = useId();
const dialog = useTemplateRef('dialog');
const shown = ref(props.data);

// Setiap perubahan memuat ulang halaman tanpa data ini, jadi yang lama tetap tampil sampai yang baru diterima.
watch(
    () => props.data,
    (data) => (data ? (shown.value = data) : router.reload({ only: [props.section] })),
    { immediate: true },
);

onMounted(() => dialog.value.showModal());
</script>

<template>
    <dialog
        ref="dialog"
        class="m-auto w-[calc(100%-2rem)] max-w-3xl rounded-2xl border border-stone-200 bg-stone-50 p-0 text-stone-900 shadow-xl backdrop:bg-stone-950/60 dark:border-stone-800 dark:bg-stone-950 dark:text-stone-100"
        :aria-labelledby="id"
        @close="$emit('close')"
    >
        <div class="flex max-h-[85vh] flex-col">
            <header class="flex items-center gap-3 border-b border-stone-200 px-5 py-3 dark:border-stone-800">
                <h2 :id="id" class="flex-1 font-semibold">{{ section === 'computer' ? 'Izin PC' : 'Skill dan alat' }}</h2>
                <button type="button" class="icon-button" aria-label="Tutup" @click="dialog.close()"><AppIcon name="close" /></button>
            </header>
            <div class="flex-1 space-y-6 overflow-y-auto p-5">
                <p v-if="!shown" class="animate-pulse text-sm text-stone-600 dark:text-stone-400" role="status">Memuat…</p>
                <template v-else-if="section === 'computer'">
                    <ComputerAccess :folders="shown.folders" :pc-access="shown.pcAccess" :command-access="shown.commandAccess" />
                    <BrowserAccess :browser="shown.browser" />
                    <DesktopAccess :desktop="shown.desktop" />
                </template>
                <template v-else>
                    <section class="space-y-3" aria-label="Skill">
                        <h3 class="font-semibold">Skill</h3>
                        <ul v-if="shown.skills.length" class="panel-list"><SkillRow v-for="skill in shown.skills" :key="skill.id" :skill="skill" /></ul>
                        <p v-else class="text-sm text-stone-500 dark:text-stone-400">Belum ada skill.</p>
                    </section>
                    <section class="space-y-3" aria-label="Alat">
                        <h3 class="font-semibold">Alat</h3>
                        <ToolServerCard v-for="server in shown.servers" :key="server.id" :server="server" />
                        <p v-if="!shown.servers.length" class="text-sm text-stone-500 dark:text-stone-400">Belum ada server.</p>
                    </section>
                </template>
            </div>
        </div>
    </dialog>
</template>
