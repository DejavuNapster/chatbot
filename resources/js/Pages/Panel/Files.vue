<script setup>
import { Link } from '@inertiajs/vue3';
import AppIcon from '../../Components/AppIcon.vue';
import PageLinks from '../../Components/PageLinks.vue';
import PanelLayout from '../../Components/PanelLayout.vue';
import SearchField from '../../Components/SearchField.vue';
import SelectionBar from '../../Components/SelectionBar.vue';
import { useSelection } from '../../composables/useSelection';
import { formatTime } from '../../lib/panel';
import { formatSize } from '../../lib/plan';

const props = defineProps({
    files: { type: Object, required: true },
    search: { type: String, required: true },
});

const selection = useSelection('/panel/files', () => props.files.data.map(({ id }) => id));
</script>

<template>
    <PanelLayout title="File" description="File dan gambar yang Anda unggah ke obrolan. File aslinya di PC Anda tidak ikut terhapus.">
        <SearchField href="/panel/files" :value="search" label="Cari nama file" />

        <div v-if="files.data.length" class="panel-list">
            <SelectionBar :selection="selection" noun="file" warning="Model tidak bisa membacanya lagi." @confirm="selection.isConfirming = true" @cancel="selection.isConfirming = false" />
            <ul class="divide-y divide-stone-200 dark:divide-stone-800">
                <li v-for="file in files.data" :key="file.id" class="flex items-center gap-3 px-4 py-2.5">
                    <input v-model="selection.chosen" type="checkbox" :value="file.id" :aria-label="`Pilih ${file.name}`" />
                    <img v-if="file.kind === 'image'" :src="file.url" alt="" class="size-10 shrink-0 rounded-md bg-stone-100 object-cover dark:bg-stone-800" loading="lazy" />
                    <span v-else class="grid size-10 shrink-0 place-items-center rounded-md bg-stone-100 text-stone-500 dark:bg-stone-800 dark:text-stone-400"><AppIcon name="file" /></span>
                    <div class="min-w-0 flex-1">
                        <a :href="file.url" target="_blank" rel="noopener" class="block truncate font-medium hover:underline">{{ file.name }}</a>
                        <p class="truncate text-sm text-stone-500 dark:text-stone-400">
                            {{ formatSize(file.size) }} · {{ formatTime(file.created_at) }} ·
                            <Link v-if="file.conversation" :href="`/c/${file.conversation.id}`" class="underline">{{ file.conversation.title }}</Link>
                            <template v-else>belum dikirim</template>
                        </p>
                    </div>
                </li>
            </ul>
        </div>
        <p v-else class="panel-list px-4 py-10 text-center text-stone-500 dark:text-stone-400">{{ search ? 'Tidak ada file yang cocok.' : 'Belum ada file yang diunggah.' }}</p>
        <PageLinks :page="files" />
    </PanelLayout>
</template>
