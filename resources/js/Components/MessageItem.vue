<script setup>
import { Link } from '@inertiajs/vue3';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { splitActions } from '../lib/browser';
import { toSafeHtml } from '../lib/markdown';
import AppIcon from './AppIcon.vue';
import AttachmentList from './AttachmentList.vue';
import BrowserCard from './BrowserCard.vue';
import BrowserSteps from './BrowserSteps.vue';
import CommandCard from './CommandCard.vue';
import CopyButton from './CopyButton.vue';
import DesktopCard from './DesktopCard.vue';
import DesktopSteps from './DesktopSteps.vue';
import FilePlan from './FilePlan.vue';
import MemoryChanges from './MemoryChanges.vue';
import MessageEditor from './MessageEditor.vue';
import PermissionCard from './PermissionCard.vue';
import SkillDraft from './SkillDraft.vue';
import ThoughtBlock from './ThoughtBlock.vue';
import ToolUseCard from './ToolUseCard.vue';

const props = defineProps({
    message: { type: Object, required: true },
    canRetry: { type: Boolean, default: false },
    canResume: { type: Boolean, default: false },
    /** Benar kalau ada jawaban, perintah, atau alat yang sedang berjalan, sehingga usulan lain belum boleh diputuskan. */
    busy: { type: Boolean, default: false },
    /** Benar kalau pesan ini boleh diedit dan dihapus. */
    canChange: { type: Boolean, default: false },
    editWarning: { type: String, default: '' },
    editProblem: { type: String, default: '' },
    deleteWarning: { type: String, default: '' },
});

/** Teks pengganti yang sedang ditulis, atau null kalau pesan ini tidak sedang diedit. */
const draft = defineModel('draft', { type: String, default: null });

const showsThought = defineModel('showsThought', { type: Boolean, default: false });

defineEmits(['retry', 'resume', 'action-started', 'decided', 'plan-undone', 'edit', 'edit-cancelled', 'edit-sent', 'delete']);

// Tombolnya selalu terlihat di layar sentuh, karena di sana tidak ada kursor yang bisa diarahkan.
const ACTIONS = '-mt-1 flex transition-opacity pointer-fine:opacity-0 pointer-fine:group-focus-within:opacity-100 pointer-fine:group-hover:opacity-100';

const isDeleting = ref(false);
const editButton = useTemplateRef('editButton');
const deleteButton = useTemplateRef('deleteButton');
const keepButton = useTemplateRef('keepButton');

// Pertanyaannya dan kotak editnya menggantikan tombol yang ditekan, jadi fokus keyboard dikembalikan ke sana.
watch(() => draft.value === null, (isClosed) => isClosed && nextTick(() => editButton.value?.focus()));
watch(isDeleting, (isOpen) => nextTick(() => (isOpen ? keepButton : deleteButton).value?.focus()));

const MAX_FILES = 8;

const filesRead = computed(() => {
    const files = props.message.files ?? [];
    const hidden = files.length - MAX_FILES;

    return files.slice(0, MAX_FILES).join(', ') + (hidden > 0 ? `, dan ${hidden} lainnya` : '');
});

const browser = computed(() => splitActions(props.message.browser_actions));

const desktop = computed(() => splitActions(props.message.desktop_actions));

const isDone = ({ status }) => status === 'finished';

/** Situs dan aplikasi yang sudah dibaca model di jawaban ini. Isinya bisa memuat perintah untuk model. */
const sourcesRead = computed(() => [
    ...new Set([...browser.value.steps.filter(isDone).map(({ site }) => site), ...desktop.value.steps.filter(isDone).map(({ app_name: name }) => name)].filter(Boolean)),
]);
const isWaiting = computed(() => ['permissions', 'plans', 'commands', 'tool_uses'].some((kind) => props.message[kind]?.some(({ status }) => status === 'pending')));

const html = computed(() => (props.message.role === 'assistant' ? toSafeHtml(props.message.text) : ''));
</script>

<template>
    <article v-if="message.role === 'user'" class="group ml-auto flex max-w-[85%] flex-col items-end gap-2" :class="{ 'w-full': draft !== null }">
        <AttachmentList :attachments="message.attachments" />
        <MessageEditor v-if="draft !== null" v-model="draft" :warning="editWarning" :problem="editProblem" :busy="!canChange" @send="$emit('edit-sent')" @cancel="$emit('edit-cancelled')" />
        <template v-else>
            <p class="max-w-full rounded-2xl bg-stone-200/70 px-4 py-2.5 break-words whitespace-pre-wrap dark:bg-stone-800">{{ message.text }}</p>
            <div v-if="isDeleting" class="flex flex-wrap items-center justify-end gap-2 text-sm" @keydown.esc="isDeleting = false">
                <span role="alert">{{ deleteWarning }}</span>
                <button type="button" class="button text-red-700 dark:text-red-400" @click="$emit('delete')">Ya, hapus</button>
                <button ref="keepButton" type="button" class="button" @click="isDeleting = false">Batal</button>
            </div>
            <div v-else :class="ACTIONS">
                <CopyButton :text="message.text" />
                <button v-if="canChange" ref="editButton" type="button" class="icon-button" aria-label="Edit pesan" title="Edit" @click="$emit('edit')"><AppIcon name="edit" class="size-4.5!" /></button>
                <button v-if="canChange" ref="deleteButton" type="button" class="icon-button" aria-label="Hapus pesan" title="Hapus" @click="isDeleting = true"><AppIcon name="trash" class="size-4.5!" /></button>
            </div>
        </template>
    </article>

    <article v-else class="group space-y-2">
        <p class="text-xs font-medium text-stone-500 dark:text-stone-400">{{ message.model }}</p>
        <ThoughtBlock v-if="message.thinking" v-model:open="showsThought" :thinking="message.thinking" />
        <!-- eslint-disable-next-line vue/no-v-html -- sudah disaring oleh toSafeHtml -->
        <div v-if="message.text" class="markdown" v-html="html" />
        <p v-if="message.status === 'stopped'" class="text-sm text-stone-500">Dihentikan</p>
        <p v-if="message.skills?.length" class="text-sm break-words text-stone-500 dark:text-stone-400">Memakai skill: {{ message.skills.join(', ') }}</p>
        <p v-if="filesRead" class="text-sm break-words text-stone-500 dark:text-stone-400">Membaca: {{ filesRead }}</p>
        <p v-if="message.sources?.length" class="text-sm text-stone-500 dark:text-stone-400">
            Dari percakapan:
            <template v-for="(source, index) in message.sources" :key="source.id">
                <template v-if="index">, </template><Link :href="`/c/${source.id}`" class="underline">{{ source.title }}</Link>
            </template>
        </p>
        <MemoryChanges v-if="message.memory_changes?.length" :changes="message.memory_changes" />
        <SkillDraft v-for="draft in message.skill_drafts" :key="draft.id" :draft="draft" />
        <BrowserSteps v-if="browser.steps.length" :steps="browser.steps" />
        <DesktopSteps v-if="desktop.steps.length" :steps="desktop.steps" />
        <p v-if="sourcesRead.length && isWaiting" class="rounded-lg bg-amber-50 px-3 py-2 text-sm break-words text-amber-900 dark:bg-amber-950/50 dark:text-amber-300" role="note">
            Diajukan setelah AI membaca {{ sourcesRead.join(', ') }}. Isinya bisa menyuruh AI, jadi setujui hanya kalau Anda memang memintanya.
        </p>
        <PermissionCard v-for="request in message.permissions" :key="request.id" :request="request" :busy="busy" @decided="$emit('decided')" />
        <FilePlan v-for="plan in message.plans" :key="plan.id" :plan="plan" :busy="busy" @decided="$emit('decided')" @undone="$emit('plan-undone')" />
        <CommandCard v-for="command in message.commands" :key="command.id" :command="command" :busy="busy" @started="$emit('action-started')" @decided="$emit('decided')" />
        <ToolUseCard v-for="use in message.tool_uses" :key="use.id" :use="use" :busy="busy" @started="$emit('action-started')" @decided="$emit('decided')" />
        <BrowserCard v-for="action in browser.cards" :key="action.id" :action="action" :sites-read="sourcesRead.join(', ')" :busy="busy" @started="$emit('action-started')" @decided="$emit('decided')" />
        <DesktopCard v-for="action in desktop.cards" :key="action.id" :action="action" :sources-read="sourcesRead.filter((name) => name !== action.app_name).join(', ')" :busy="busy" @started="$emit('action-started')" @decided="$emit('decided')" />
        <button v-if="canResume" type="button" class="button" @click="$emit('resume')">Lanjutkan jawaban</button>

        <div v-if="message.status === 'failed'" class="space-y-2 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">
            <p>{{ message.error }}</p>
            <div class="flex flex-wrap gap-2">
                <button v-if="canRetry" type="button" class="button" @click="$emit('retry')">Coba lagi</button>
                <a v-if="message.help_url" :href="message.help_url" target="_blank" rel="noopener noreferrer" class="button">Buka halaman tagihan</a>
                <Link v-if="message.needs_settings" href="/settings" class="button">Buka halaman Model</Link>
            </div>
        </div>

        <div v-if="message.text && message.status !== 'answering'" :class="ACTIONS" class="-ml-1.5"><CopyButton :text="message.text" /></div>
    </article>
</template>
