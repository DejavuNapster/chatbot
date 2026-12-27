<script setup>
import { computed, ref } from 'vue';
import { describeRequest, siteOf } from '../lib/browser';
import { isRunning } from '../lib/command';
import { post, RequestFailed } from '../lib/http';
import RevealedText from './RevealedText.vue';

const props = defineProps({
    action: { type: Object, required: true },
    /** Benar kalau ada jawaban, perintah, atau tindakan lain yang sedang berjalan. */
    busy: { type: Boolean, default: false },
    /** Situs dan aplikasi yang sudah dibaca model sebelum meminta ini. */
    sitesRead: { type: String, default: '' },
});

const emit = defineEmits(['started', 'decided']);

const text = computed(() => describeRequest(props.action));
const isPending = computed(() => props.action.status === 'pending');

/** Formulir bisa dikirim ke situs lain dari yang sedang terbuka. */
const otherSite = computed(() => {
    const target = siteOf(props.action.target);

    return target && target !== props.action.site ? target : '';
});

const isSending = ref(false);
const isStopping = ref(false);
const problem = ref('');

async function decide(choice) {
    isSending.value = true;
    problem.value = '';

    try {
        await post(`/browser-actions/${props.action.id}/${choice}`);
    } catch (error) {
        problem.value = error instanceof RequestFailed ? error.message : 'Terjadi kesalahan. Muat ulang halaman untuk melihat hasilnya.';
    } finally {
        isSending.value = false;
    }

    emit('decided');
}

function run() {
    emit('started');

    // Baru dijawab setelah halamannya selesai dimuat.
    return decide('run');
}

async function stop() {
    isStopping.value = true;
    await post(`/browser-actions/${props.action.id}/stop`).catch(() => (isStopping.value = false));
}
</script>

<template>
    <section class="overflow-hidden rounded-lg border border-stone-200 text-sm dark:border-stone-800" :class="{ 'border-teal-600 dark:border-teal-600': isPending }" :aria-label="text.title">
        <header class="flex flex-wrap items-center gap-x-3 gap-y-2 px-3 py-2">
            <p class="min-w-0 flex-1 basis-48 break-words">
                <span class="font-medium" :class="{ 'animate-pulse': isRunning(action) }"><RevealedText :text="text.title" /></span>
                <span class="text-stone-500 dark:text-stone-400"> · {{ text.state }}</span>
            </p>
            <button v-if="isRunning(action)" type="button" class="button" :disabled="isStopping" @click="stop">Stop</button>
        </header>

        <div v-if="isPending" class="space-y-2 border-t border-stone-200 px-3 py-3 dark:border-stone-800">
            <p class="break-all text-stone-500 dark:text-stone-400">{{ action.kind === 'buka' ? 'Alamat' : 'Di halaman' }}: <RevealedText :text="action.url" /></p>
            <p v-if="action.text">
                <span class="text-stone-500 dark:text-stone-400">Yang diketik: </span><RevealedText :text="action.text" /><span v-if="action.sends" class="text-stone-500 dark:text-stone-400">, lalu Enter</span>
            </p>
            <div v-if="action.fields.length">
                <p class="text-stone-500 dark:text-stone-400">Isi formulir yang dikirim:</p>
                <dl class="mt-1 divide-y divide-stone-200 rounded bg-stone-100 px-3 dark:divide-stone-700 dark:bg-stone-800">
                    <div v-for="(field, index) in action.fields" :key="index" class="flex flex-wrap gap-x-3 py-1.5">
                        <dt class="min-w-0 basis-40 break-words text-stone-500 dark:text-stone-400"><RevealedText :text="field.name" /></dt>
                        <dd class="min-w-0 flex-1 basis-40 break-words"><RevealedText :text="field.value" /></dd>
                    </div>
                </dl>
            </div>
            <p v-if="otherSite" class="break-words text-amber-800 dark:text-amber-400">Dikirim ke situs lain: {{ otherSite }}</p>
            <p v-if="action.reason" class="text-amber-800 dark:text-amber-400">{{ action.reason }}</p>
            <p v-if="action.asks === 'site' && sitesRead" class="break-words text-amber-800 dark:text-amber-400">Diminta setelah AI membaca {{ sitesRead }}. Periksa alamatnya, karena isinya bisa menyuruh AI membuka situs lain.</p>
            <p v-if="action.asks === 'site'">{{ text.effect }}</p>
        </div>
        <p v-else-if="action.status === 'failed' && action.note" class="border-t border-stone-200 px-3 py-2 break-words text-stone-600 dark:border-stone-800 dark:text-stone-400">{{ action.note }}</p>

        <footer v-if="isPending" class="flex flex-wrap items-center gap-2 border-t border-stone-200 px-3 py-2 dark:border-stone-800">
            <button type="button" class="button button-primary" :disabled="busy || isSending" @click="run">{{ text.button }}</button>
            <button type="button" class="button" :disabled="busy || isSending" @click="decide('decline')">Jangan</button>
            <p class="min-w-0 flex-1 basis-56 text-stone-500 dark:text-stone-400">
                {{ action.asks === 'site' ? 'Mengirim formulir, membeli, dan menghapus tetap ditanyakan. Jangan izinkan situs bank atau email utama.' : text.effect }}
            </p>
        </footer>
        <p v-if="problem" class="border-t border-stone-200 px-3 py-2 text-red-700 dark:border-stone-800 dark:text-red-400" role="alert">{{ problem }}</p>
    </section>
</template>
