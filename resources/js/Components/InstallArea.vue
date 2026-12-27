<script setup>
import { computed, ref, watch } from 'vue';
import { findServers, findSkillLink } from '../lib/install';
import AppIcon from './AppIcon.vue';
import SkillImport from './SkillImport.vue';
import ToolInstall from './ToolInstall.vue';

defineProps({ skills: { type: Array, required: true } });

const emit = defineEmits(['send']);

/** Isi kolom pesan. JSON dan tautan yang sudah terpasang dihapus dari sini. */
const text = defineModel({ type: String, required: true });

/** Kartu yang dibuka dari tombol +, lampiran, atau tautan. `kind` berisi 'skill' atau 'tools'. */
const panel = ref(null);
const notice = ref(null);
const dismissedLink = ref(null);
let nextKey = 0;

const servers = computed(() => findServers(text.value));
const link = computed(() => {
    const found = servers.value ? null : findSkillLink(text.value);

    return found === dismissedLink.value ? null : found;
});

function open(kind, source = null) {
    notice.value = null;
    panel.value = { kind, source, key: nextKey++ };
}

const plural = (tools) => (tools ? `${tools} alat` : 'tanpa alat');

function onToolsInstalled({ name, tools }) {
    notice.value = { text: `${name} terpasang dengan ${plural(tools)}. Setiap pemakaiannya tetap menunggu persetujuan Anda.` };
}

function onSkillSaved(name) {
    const url = panel.value.source?.url;

    notice.value = { text: `Skill “${name}” terpasang.`, skill: name };

    if (url) {
        text.value = text.value.replace(text.value.includes(`${url} `) ? `${url} ` : url, '').trim();
    }
}

function closePanel() {
    // Tautan yang batal diambil tidak ditawarkan lagi.
    dismissedLink.value = panel.value.source?.url ?? dismissedLink.value;
    panel.value = null;
}

function useSkill() {
    text.value = `/${notice.value.skill} ${text.value}`;
    notice.value = null;
}

watch(text, (value) => {
    if (value === '') {
        dismissedLink.value = null;
    }
});

/** `isBlocking` benar selama isi pesannya adalah JSON server, karena key di dalamnya akan ikut terkirim ke model. */
defineExpose({ open, isBlocking: computed(() => servers.value !== null) });

const CARD = 'flex max-h-[55vh] flex-col overflow-hidden rounded-2xl border border-teal-600 bg-white shadow-sm dark:bg-stone-900';
const BODY = 'min-h-0 space-y-3 overflow-y-auto p-4';
</script>

<template>
    <div class="space-y-2 empty:hidden">
        <section v-if="servers" :class="CARD" aria-label="Pasang alat">
            <div :class="BODY">
                <h2 class="font-semibold">Pasang alat</h2>
                <p v-if="servers.json === null" class="text-sm text-red-700 dark:text-red-400" role="alert">JSON servernya belum lengkap atau salah tulis. Tempel seluruh isinya, dari kurung kurawal pertama sampai terakhir.</p>
                <ToolInstall v-else :json="servers.json" @installed="onToolsInstalled" @close="text = servers.rest" />
            </div>
            <!-- Di luar bagian yang bisa digulir, supaya selalu terlihat kenapa pesannya belum terkirim. -->
            <p class="border-t border-stone-200 px-4 py-3 text-sm text-stone-600 dark:border-stone-800 dark:text-stone-400">
                Pesan ini belum dikirim, supaya key di dalamnya tidak sampai ke model.
                <button type="button" class="underline hover:text-stone-900 dark:hover:text-stone-100" @click="emit('send')">Kirim sebagai pesan biasa</button>
            </p>
        </section>
        <section v-else-if="panel" :key="panel.key" :class="CARD" :aria-label="panel.kind === 'skill' ? 'Pasang skill' : 'Pasang alat'">
            <div :class="BODY">
                <h2 class="font-semibold">{{ panel.kind === 'skill' ? 'Pasang skill' : 'Pasang alat' }}</h2>
                <SkillImport v-if="panel.kind === 'skill'" :skills="skills" :source="panel.source" @saved="onSkillSaved" @close="closePanel" />
                <ToolInstall v-else @installed="onToolsInstalled" @close="closePanel" />
            </div>
        </section>
        <p v-else-if="link" class="flex flex-wrap items-center gap-2 rounded-xl border border-stone-200 px-3 py-2 text-sm dark:border-stone-800">
            <span class="min-w-0 flex-1 basis-56">Tautan GitHub ini berisi skill?</span>
            <button type="button" class="button" @click="open('skill', { url: link })">Ambil skill</button>
            <button type="button" class="icon-button" aria-label="Tutup tawaran ini" @click="dismissedLink = link"><AppIcon name="close" class="size-4!" /></button>
        </p>

        <p v-if="notice" class="flex flex-wrap items-center gap-2 rounded-xl border border-teal-600 px-3 py-2 text-sm" role="status">
            <AppIcon name="check" class="size-4.5! text-teal-700 dark:text-teal-500" />
            <span class="min-w-0 flex-1 basis-56 break-words">{{ notice.text }}</span>
            <button v-if="notice.skill" type="button" class="button" @click="useSkill">Pakai sekarang</button>
            <button type="button" class="icon-button" aria-label="Tutup pemberitahuan" @click="notice = null"><AppIcon name="close" class="size-4!" /></button>
        </p>
    </div>
</template>
