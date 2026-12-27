<script setup>
import { Link } from '@inertiajs/vue3';
import PageLinks from '../../Components/PageLinks.vue';
import PanelLayout from '../../Components/PanelLayout.vue';
import RevealedText from '../../Components/RevealedText.vue';
import ToolUseDetails from '../../Components/ToolUseDetails.vue';
import { describeRequest } from '../../lib/browser';
import { describeCommand } from '../../lib/command';
import { describeAppRequest } from '../../lib/desktop';
import { formatTime } from '../../lib/panel';
import { groupItems, outcomeOf, PLAN_TITLES } from '../../lib/plan';
import { describeToolUse } from '../../lib/tools';

defineProps({ actions: { type: Object, required: true } });

const describePlan = (plan) => ({ title: PLAN_TITLES[plan.status], detail: [plan.is_automatic && 'otomatis', outcomeOf(plan).summary].filter(Boolean).join(' · ') });
const describeBrowser = (action) => ({ title: describeRequest(action).title, detail: describeRequest(action).state });
const describeApp = (action) => ({ title: describeAppRequest(action).title, detail: describeAppRequest(action).state });
const describe = ({ kind, details }) => ({ command: describeCommand, plan: describePlan, tool: describeToolUse, browser: describeBrowser, desktop: describeApp })[kind](details);
const summaryOf = ({ items }) => groupItems(items).map(({ title, entries }) => `${title}: ${entries.length}`).join(', ');
</script>

<template>
    <PanelLayout title="Riwayat tindakan" description="Perintah, perubahan file, alat, dan tindakan di browser atau aplikasi yang pernah diajukan model. Halaman ini hanya untuk dilihat, dan persetujuannya tetap di obrolan.">
        <ul v-if="actions.data.length" class="panel-list">
            <li v-for="action in actions.data" :key="`${action.kind}-${action.details.id}`">
                <details class="group">
                    <summary class="flex cursor-pointer flex-wrap items-baseline gap-x-3 gap-y-1 px-4 py-3 hover:bg-stone-50 dark:hover:bg-stone-800/50">
                        <span class="font-medium">{{ describe(action).title }}</span>
                        <span v-if="describe(action).detail" class="text-sm text-stone-500 dark:text-stone-400">{{ describe(action).detail }}</span>
                        <span class="ml-auto text-sm text-stone-500 dark:text-stone-400">{{ formatTime(action.created_at) }}</span>
                        <span class="basis-full truncate text-sm text-stone-600 group-open:hidden dark:text-stone-400">
                            <code v-if="action.kind === 'command'" class="font-mono text-xs">{{ action.details.command }}</code>
                            <template v-else-if="action.kind === 'tool'">{{ action.details.server_name }}</template>
                            <template v-else-if="action.kind === 'browser'">{{ action.details.url }}</template>
                            <template v-else-if="action.kind === 'desktop'">{{ action.details.app_name }}</template>
                            <template v-else>{{ summaryOf(action.details) }}</template>
                        </span>
                    </summary>
                    <div class="space-y-3 px-4 pb-4 text-sm">
                        <template v-if="action.kind === 'command'">
                            <p v-if="action.details.purpose"><span class="text-stone-500 dark:text-stone-400">Tujuan menurut model: </span><RevealedText :text="action.details.purpose" /></p>
                            <pre class="rounded-lg bg-stone-100 px-3 py-2 font-mono text-xs dark:bg-stone-800"><RevealedText :text="action.details.command" /></pre>
                            <p class="break-words text-stone-500 dark:text-stone-400">Folder: <RevealedText :text="action.details.folder" /></p>
                            <pre v-if="action.details.output" class="max-h-80 overflow-y-auto rounded-lg border border-stone-200 px-3 py-2 font-mono text-xs dark:border-stone-800" tabindex="0" aria-label="Hasil perintah"><RevealedText :text="action.details.output" /></pre>
                        </template>
                        <template v-else-if="action.kind === 'tool'">
                            <p class="text-stone-500 dark:text-stone-400">Server: <RevealedText :text="action.details.server_name" /></p>
                            <ToolUseDetails :use="action.details" />
                        </template>
                        <template v-else-if="action.kind === 'browser'">
                            <p class="break-all text-stone-500 dark:text-stone-400">Alamat: <RevealedText :text="action.details.url ?? ''" /></p>
                            <p v-if="action.details.text" class="break-words">Yang diketik: <RevealedText :text="action.details.text" /></p>
                            <p v-if="action.details.note" class="break-words">{{ action.details.note }}</p>
                        </template>
                        <template v-else-if="action.kind === 'desktop'">
                            <p class="break-words text-stone-500 dark:text-stone-400">Aplikasi: <RevealedText :text="action.details.app_name" /></p>
                            <p v-if="action.details.window" class="break-words text-stone-500 dark:text-stone-400">Jendela: <RevealedText :text="action.details.window" /></p>
                            <p v-if="action.details.text" class="break-words whitespace-pre-wrap">Yang diketik: <RevealedText :text="action.details.text" /></p>
                            <p v-if="action.details.note" class="break-words">{{ action.details.note }}</p>
                        </template>
                        <template v-else>
                            <div v-for="group in groupItems(action.details.items)" :key="group.title">
                                <p class="font-medium">{{ group.title }}</p>
                                <ul class="text-stone-600 dark:text-stone-400">
                                    <li v-for="entry in group.entries" :key="entry.item.id" class="break-words">{{ entry.label }}<span v-if="entry.item.note"> · {{ entry.item.note }}</span></li>
                                </ul>
                            </div>
                        </template>
                        <p v-if="action.conversation">
                            Dari percakapan <Link :href="`/c/${action.conversation.id}`" class="underline">{{ action.conversation.title }}</Link>
                        </p>
                    </div>
                </details>
            </li>
        </ul>
        <p v-else class="panel-list px-4 py-10 text-center text-stone-500 dark:text-stone-400">Belum ada perintah, perubahan file, alat, atau tindakan di browser dan aplikasi.</p>
        <PageLinks :page="actions" />
    </PanelLayout>
</template>
