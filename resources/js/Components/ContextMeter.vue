<script setup>
import { computed, ref, useTemplateRef, watch } from 'vue';
import { get } from '../lib/http';
import { describeContext, formatTokens } from '../lib/usage';
import AccountQuota from './AccountQuota.vue';
import UsageBar from './UsageBar.vue';

const props = defineProps({
    conversationId: { type: String, default: null },
    model: { type: Object, required: true },
    busy: { type: Boolean, default: false },
    /** Arah bukanya: "up" kalau tombolnya di bagian bawah layar. */
    opens: { type: String, default: 'down' },
});

const emit = defineEmits(['compact']);

const RADIUS = 7;
const LENGTH = 2 * Math.PI * RADIUS;

const root = useTemplateRef('root');
const toggle = useTemplateRef('toggle');
const isOpen = ref(false);
const context = ref(null);
const shown = computed(() => (context.value ? describeContext(context.value) : null));
const summary = computed(() => {
    if (!shown.value) {
        return 'Kuota';
    }

    return shown.value.percent === null ? `Konteks terpakai ${shown.value.text}` : `Konteks terpakai ${shown.value.percent}%`;
});

watch(
    () => [props.conversationId, props.model.id, props.busy],
    async ([conversationId, modelId, isBusy]) => {
        if (!conversationId || isBusy) {
            return;
        }

        const url = `/c/${conversationId}/context?model_id=${modelId}`;
        const measured = await get(url).catch(() => null);

        // Jawaban untuk model yang sudah diganti tidak boleh menimpa yang baru.
        if (props.conversationId === conversationId && props.model.id === modelId) {
            context.value = measured;
        }
    },
    { immediate: true },
);

function close() {
    isOpen.value = false;
    toggle.value.focus();
}

function closeWhenLeaving({ relatedTarget }) {
    if (!root.value.contains(relatedTarget)) {
        isOpen.value = false;
    }
}

function compact() {
    isOpen.value = false;
    emit('compact');
}
</script>

<template>
    <div v-if="context || model.account" ref="root" class="sm:relative" @focusout="closeWhenLeaving" @keydown.esc="close">
        <button ref="toggle" type="button" class="icon-button" aria-haspopup="dialog" :aria-expanded="isOpen" :aria-label="`${summary}. Lihat rincian`" :title="summary" @mousedown.prevent @click="isOpen = !isOpen; toggle.focus()">
            <svg class="size-5 -rotate-90" viewBox="0 0 20 20" fill="none" stroke-width="2.5" aria-hidden="true">
                <circle cx="10" cy="10" :r="RADIUS" class="stroke-stone-300 dark:stroke-stone-600" />
                <circle
                    v-if="shown?.percent"
                    cx="10"
                    cy="10"
                    :r="RADIUS"
                    stroke-linecap="round"
                    :class="shown.isNearLimit ? 'stroke-amber-600 dark:stroke-amber-500' : 'stroke-teal-600 dark:stroke-teal-500'"
                    :stroke-dasharray="`${(shown.percent / 100) * LENGTH} ${LENGTH}`"
                />
            </svg>
        </button>

        <div
            v-if="isOpen"
            class="absolute z-10 space-y-4 rounded-xl border border-stone-200 bg-white p-4 text-sm shadow-xl max-sm:inset-x-0 sm:right-0 sm:w-80 dark:border-stone-700 dark:bg-stone-900"
            :class="opens === 'up' ? 'bottom-full mb-2' : 'top-full mt-2'"
            role="dialog"
            aria-label="Konteks dan kuota"
            tabindex="-1"
            @mousedown.prevent
        >
            <section v-if="shown" class="space-y-1.5">
                <p class="flex justify-between gap-3">
                    <span class="font-medium">Konteks</span>
                    <span class="tabular-nums">{{ shown.text }}</span>
                </p>
                <UsageBar v-if="shown.percent !== null" label="Konteks terpakai" :percent="shown.percent" :is-warning="shown.isNearLimit" />
                <p class="text-xs text-stone-500 dark:text-stone-400">Perkiraan untuk pesan berikutnya. Percakapan diringkas otomatis di sekitar {{ formatTokens(context.limit) }} token.</p>
                <button type="button" class="button mt-1 w-full" :disabled="busy || !context.can_compact" @click="compact">Ringkas sekarang</button>
                <p v-if="!context.can_compact" class="text-xs text-stone-500 dark:text-stone-400">Percakapan ini masih pendek, jadi belum ada yang perlu diringkas.</p>
            </section>
            <section v-if="model.account" :class="{ 'border-t border-stone-200 pt-4 dark:border-stone-700': shown }">
                <AccountQuota :key="model.account" :driver="model.account" />
            </section>
        </div>
    </div>
</template>
