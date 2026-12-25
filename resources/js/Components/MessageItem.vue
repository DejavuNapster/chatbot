<script setup>
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';
import { toSafeHtml } from '../lib/markdown';
import AttachmentList from './AttachmentList.vue';
import CommandCard from './CommandCard.vue';
import FilePlan from './FilePlan.vue';
import MemoryChanges from './MemoryChanges.vue';
import SkillDraft from './SkillDraft.vue';

const props = defineProps({
    message: { type: Object, required: true },
    canRetry: { type: Boolean, default: false },
    canResume: { type: Boolean, default: false },
    /** Benar kalau ada jawaban atau perintah yang sedang berjalan, sehingga usulan lain belum boleh diputuskan. */
    busy: { type: Boolean, default: false },
});

defineEmits(['retry', 'resume', 'command-started', 'decided', 'plan-undone']);

const MAX_FILES = 8;

const filesRead = computed(() => {
    const files = props.message.files ?? [];
    const hidden = files.length - MAX_FILES;

    return files.slice(0, MAX_FILES).join(', ') + (hidden > 0 ? `, dan ${hidden} lainnya` : '');
});

const html = computed(() => (props.message.role === 'assistant' ? toSafeHtml(props.message.text) : ''));
</script>

<template>
    <article v-if="message.role === 'user'" class="ml-auto flex max-w-[85%] flex-col items-end gap-2">
        <AttachmentList :attachments="message.attachments" />
        <p class="rounded-2xl rounded-br-md bg-teal-700 px-4 py-2.5 break-words whitespace-pre-wrap text-white">{{ message.text }}</p>
    </article>

    <article v-else class="space-y-2">
        <p class="text-xs font-medium text-stone-500 dark:text-stone-400">{{ message.model }}</p>
        <!-- eslint-disable-next-line vue/no-v-html -- sudah disaring oleh toSafeHtml -->
        <div v-if="message.text" class="markdown" v-html="html" />
        <p v-if="message.status === 'stopped'" class="text-sm text-stone-500">Dihentikan</p>
        <p v-if="message.skills?.length" class="text-sm break-words text-stone-500 dark:text-stone-400">Memakai jurus: {{ message.skills.join(', ') }}</p>
        <p v-if="filesRead" class="text-sm break-words text-stone-500 dark:text-stone-400">Membaca: {{ filesRead }}</p>
        <p v-if="message.sources?.length" class="text-sm text-stone-500 dark:text-stone-400">
            Dari percakapan:
            <template v-for="(source, index) in message.sources" :key="source.id">
                <template v-if="index">, </template><Link :href="`/c/${source.id}`" class="underline">{{ source.title }}</Link>
            </template>
        </p>
        <MemoryChanges v-if="message.memory_changes?.length" :changes="message.memory_changes" />
        <SkillDraft v-for="draft in message.skill_drafts" :key="draft.id" :draft="draft" />
        <FilePlan v-for="plan in message.plans" :key="plan.id" :plan="plan" :busy="busy" @decided="$emit('decided')" @undone="$emit('plan-undone')" />
        <CommandCard v-for="command in message.commands" :key="command.id" :command="command" :busy="busy" @started="$emit('command-started')" @decided="$emit('decided')" />
        <button v-if="canResume" type="button" class="button" @click="$emit('resume')">Lanjutkan jawaban</button>

        <div v-if="message.status === 'failed'" class="space-y-2 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">
            <p>{{ message.error }}</p>
            <div class="flex flex-wrap gap-2">
                <button v-if="canRetry" type="button" class="button" @click="$emit('retry')">Coba lagi</button>
                <a v-if="message.help_url" :href="message.help_url" target="_blank" rel="noopener noreferrer" class="button">Buka halaman tagihan</a>
                <Link v-if="message.needs_settings" href="/settings" class="button">Buka Pengaturan</Link>
            </div>
        </div>
    </article>
</template>
