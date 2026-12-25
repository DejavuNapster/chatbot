<script setup>
import { Link, router } from '@inertiajs/vue3';
import { ref } from 'vue';
import AppIcon from '../../Components/AppIcon.vue';
import PageLinks from '../../Components/PageLinks.vue';
import PanelLayout from '../../Components/PanelLayout.vue';
import SearchField from '../../Components/SearchField.vue';
import SelectionBar from '../../Components/SelectionBar.vue';
import { useSelection } from '../../composables/useSelection';
import { formatTime } from '../../lib/panel';

const props = defineProps({
    conversations: { type: Object, required: true },
    search: { type: String, required: true },
});

const selection = useSelection('/panel/conversations', () => props.conversations.data.map(({ id }) => id));

const renaming = ref(null);
const title = ref('');

function startRenaming(conversation) {
    renaming.value = conversation.id;
    title.value = conversation.title;
}

function rename() {
    router.patch(`/c/${renaming.value}`, { title: title.value }, { preserveScroll: true, preserveState: true, onSuccess: () => (renaming.value = null) });
}
</script>

<template>
    <PanelLayout title="Percakapan" description="Cari di judul dan isi semua percakapan.">
        <SearchField href="/panel/conversations" :value="search" label="Cari percakapan" />

        <div v-if="conversations.data.length" class="panel-list">
            <SelectionBar :selection="selection" noun="percakapan" warning="File dan usulannya ikut terhapus." @confirm="selection.isConfirming = true" @cancel="selection.isConfirming = false" />
            <ul class="divide-y divide-stone-200 dark:divide-stone-800">
                <li v-for="conversation in conversations.data" :key="conversation.id" class="flex items-center gap-3 px-4 py-2.5">
                    <form v-if="renaming === conversation.id" class="flex flex-1 flex-wrap gap-2" @submit.prevent="rename">
                        <input v-model="title" class="field flex-1 basis-56" maxlength="255" required autofocus aria-label="Judul percakapan" @keydown.esc="renaming = null" />
                        <button class="button button-primary">Simpan</button>
                        <button type="button" class="button" @click="renaming = null">Batal</button>
                    </form>
                    <template v-else>
                        <input v-model="selection.chosen" type="checkbox" :value="conversation.id" :aria-label="`Pilih ${conversation.title}`" />
                        <Link :href="`/c/${conversation.id}`" class="group min-w-0 flex-1">
                            <span class="block truncate font-medium group-hover:underline">{{ conversation.title }}</span>
                            <span class="block text-sm text-stone-500 dark:text-stone-400">{{ formatTime(conversation.updated_at) }} · {{ conversation.messages_count }} pesan</span>
                        </Link>
                        <button type="button" class="icon-button" :aria-label="`Ubah judul ${conversation.title}`" title="Ubah judul" @click="startRenaming(conversation)"><AppIcon name="edit" /></button>
                    </template>
                </li>
            </ul>
        </div>
        <p v-else class="panel-list px-4 py-10 text-center text-stone-500 dark:text-stone-400">{{ search ? 'Tidak ada percakapan yang cocok.' : 'Belum ada percakapan.' }}</p>
        <PageLinks :page="conversations" />
    </PanelLayout>
</template>
