<script setup>
import { onBeforeUnmount, onMounted, ref, useId } from 'vue';

defineProps({
    title: { type: String, required: true },
    detail: { type: String, required: true },
    slowDetail: { type: String, default: '' },
});

const SLOW_AFTER = 6000;

const id = useId();
const dialog = ref(null);
const isSlow = ref(false);
let timer = null;

onMounted(() => {
    dialog.value.showModal();
    timer = setTimeout(() => (isSlow.value = true), SLOW_AFTER);
});

onBeforeUnmount(() => {
    clearTimeout(timer);
    // Ditutup dulu supaya fokus kembali ke tombol yang tadi ditekan.
    dialog.value.close();
});
</script>

<template>
    <Teleport to="body">
        <dialog
            ref="dialog"
            closedby="none"
            class="animate-appear backdrop:animate-appear m-auto w-[calc(100%-2rem)] max-w-sm rounded-2xl border border-stone-200 bg-white p-8 text-stone-900 shadow-xl outline-none backdrop:bg-stone-950/60 dark:border-stone-800 dark:bg-stone-900 dark:text-stone-100"
            :aria-labelledby="`${id}-title`"
            :aria-describedby="`${id}-detail`"
            @cancel.prevent
        >
            <div class="flex flex-col items-center gap-5 text-center">
                <svg class="size-10 animate-spin text-teal-700 motion-reduce:animate-pulse dark:text-teal-500" viewBox="0 0 40 40" fill="none" stroke="currentColor" stroke-width="4" aria-hidden="true">
                    <circle cx="20" cy="20" r="17" class="opacity-20" />
                    <path d="M20 3a17 17 0 0 1 17 17" stroke-linecap="round" />
                </svg>

                <div class="space-y-1.5">
                    <h2 :id="`${id}-title`" class="font-semibold">{{ title }}</h2>
                    <p :id="`${id}-detail`" class="text-sm break-words text-stone-600 dark:text-stone-400">{{ detail }}</p>
                </div>

                <p v-if="slowDetail && isSlow" class="text-sm text-stone-600 dark:text-stone-400" role="status">{{ slowDetail }}</p>
            </div>
        </dialog>
    </Teleport>
</template>
