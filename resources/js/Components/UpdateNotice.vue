<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, useId, useTemplateRef } from 'vue';
import { post } from '../lib/http';
import AppIcon from './AppIcon.vue';
import UpdateDetails from './UpdateDetails.vue';

/** Pemberitahuan versi baru di bilah samping. Pemeriksaannya juga dimulai dari sini, setelah halamannya tampil. */
defineProps({
    isCollapsed: { type: Boolean, default: false },
});

const page = usePage();
const release = computed(() => page.props.update.release);

onMounted(async () => {
    if (page.props.update.is_due) {
        // Kegagalan pemeriksaan otomatis tidak perlu diketahui pengguna. Halaman Pembaruan yang menjelaskannya.
        await post('/panel/updates/check').catch(() => null);
        router.reload({ only: ['update'] });
    }
});

const id = useId();
const dialog = useTemplateRef('dialog');
const isOpen = ref(false);

async function open() {
    isOpen.value = true;
    await nextTick();
    dialog.value.showModal();
}
</script>

<template>
    <div v-if="release">
        <button type="button" class="nav-item w-full bg-teal-700/10 font-medium text-teal-900 hover:bg-teal-700/20 dark:text-teal-200" :aria-label="`Versi ${release.version} tersedia`" :title="isCollapsed ? `Versi ${release.version} tersedia` : undefined" @click="open">
            <AppIcon name="update" /><span v-if="!isCollapsed">Versi {{ release.version }} tersedia</span>
        </button>

        <Teleport to="body">
            <dialog
                v-if="isOpen"
                ref="dialog"
                class="m-auto w-[calc(100%-2rem)] max-w-lg rounded-2xl border border-stone-200 bg-white p-0 text-stone-900 shadow-xl backdrop:bg-stone-950/60 dark:border-stone-800 dark:bg-stone-900 dark:text-stone-100"
                :aria-labelledby="id"
                @close="isOpen = false"
            >
                <div class="flex max-h-[85vh] flex-col">
                    <header class="flex items-center gap-3 border-b border-stone-200 px-5 py-3 dark:border-stone-800">
                        <h2 :id="id" class="flex-1 font-semibold">Versi {{ release.version }} tersedia</h2>
                        <button type="button" class="icon-button" aria-label="Tutup" @click="dialog.close()"><AppIcon name="close" /></button>
                    </header>
                    <UpdateDetails class="overflow-y-auto p-5" :release="release" :can-install="page.props.update.can_install" />
                </div>
            </dialog>
        </Teleport>
    </div>
</template>
