<script setup>
import { Link, router } from '@inertiajs/vue3';
import { computed, nextTick, onMounted, ref, useId, useTemplateRef } from 'vue';
import { post } from '../lib/http';
import AccountSignIn from './AccountSignIn.vue';

const props = defineProps({
    guide: { type: Object, required: true },
    // Panduan API key untuk penyedia yang sama, kalau masih bisa dipakai.
    keyGuide: { type: Object, default: null },
});

const emit = defineEmits(['close']);

const id = useId();
const dialog = useTemplateRef('dialog');
const heading = useTemplateRef('heading');

const guide = ref(props.guide);
const step = ref(props.guide.steps[0]);
const position = computed(() => guide.value.steps.indexOf(step.value) + 1);
const title = computed(() => ({
    account: `Pakai langganan ${guide.value.name}`,
    key: `Buat API key ${guide.value.name}`,
    paste: 'Tempel API key',
    model: 'Pilih model dan coba',
})[step.value]);
const apiKey = ref('');
const models = ref([]);
const chosen = ref('');
const makeDefault = ref(false);
const isWorking = ref(false);
const problem = ref(null);
const answeredBy = ref('');

async function goTo(next) {
    step.value = next;
    problem.value = null;
    await nextTick();
    // Pembaca layar mengumumkan langkah barunya.
    heading.value.focus();
}

async function send(action) {
    isWorking.value = true;
    problem.value = null;

    try {
        await action();
    } catch (error) {
        problem.value = { message: error.message, helpUrl: error.helpUrl ?? null };
    } finally {
        isWorking.value = false;
    }
}

function useApiKey() {
    guide.value = props.keyGuide;

    return goTo('key');
}

function connect() {
    return send(async () => {
        const response = await post('/settings/connections', { driver: guide.value.driver, api_key: apiKey.value.trim() });

        models.value = (await response.json()).models;
        apiKey.value = '';
        await goTo('model');
    });
}

function tryModel() {
    return send(async () => {
        answeredBy.value = '';
        const response = await post(`/settings/models/${chosen.value}/try`, { make_default: makeDefault.value });

        answeredBy.value = (await response.json()).name;
    });
}

/** Provider baru muncul di halaman Model setelah dialog ditutup. */
function close() {
    if (step.value === 'model') {
        router.reload();
    }

    emit('close');
}

function keepOpenWhileWorking(event) {
    if (isWorking.value) {
        event.preventDefault();
    }
}

onMounted(() => dialog.value.showModal());
</script>

<template>
    <dialog
        ref="dialog"
        closedby="closerequest"
        class="m-auto w-[calc(100%-2rem)] max-w-lg rounded-2xl border border-stone-200 bg-white p-0 text-stone-900 shadow-xl backdrop:bg-stone-950/60 dark:border-stone-800 dark:bg-stone-900 dark:text-stone-100"
        :aria-labelledby="`${id}-judul`"
        @cancel="keepOpenWhileWorking"
        @close="close"
    >
        <div class="space-y-5 p-6">
            <header>
                <p class="text-sm text-stone-600 dark:text-stone-400">Langkah {{ position }} dari {{ guide.steps.length }}</p>
                <h2 :id="`${id}-judul`" ref="heading" tabindex="-1" class="font-semibold outline-none">
                    {{ title }}
                </h2>
            </header>

            <AccountSignIn v-if="step === 'account'" :driver="guide.driver" action="Pakai langganan ini" :is-working="isWorking" @ready="connect" @cancel="dialog.close()">
                <button v-if="keyGuide" type="button" class="mr-auto underline" :disabled="isWorking" @click="useApiKey">Pakai API key saja</button>
            </AccountSignIn>

            <div v-else-if="step === 'key'" class="space-y-4 text-sm">
                <p>Buka {{ guide.keyPage }}, masuk dengan akun Anda, lalu buat API key baru dan salin.</p>
                <a :href="guide.keyUrl" target="_blank" rel="noopener noreferrer" class="button inline-block">Buka {{ guide.keyPage }}</a>
                <p>
                    {{ guide.credit }}
                    <a :href="guide.creditUrl" target="_blank" rel="noopener noreferrer" class="underline">Cara klaim kredit</a>
                </p>
                <p v-if="guide.warning" class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200">{{ guide.warning }}</p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="button" @click="dialog.close()">Batal</button>
                    <button type="button" class="button button-primary" @click="goTo('paste')">Key sudah disalin</button>
                </div>
            </div>

            <form v-else-if="step === 'paste'" class="space-y-4 text-sm" @submit.prevent="connect">
                <label class="block space-y-1">
                    <span class="font-medium">API key {{ guide.name }}</span>
                    <input v-model="apiKey" type="password" class="field" autocomplete="off" spellcheck="false" :disabled="isWorking" />
                </label>
                <p class="text-stone-600 dark:text-stone-400">Key disimpan terenkripsi di PC ini, dan hanya dikirim ke {{ guide.name }}.</p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="button" :disabled="isWorking" @click="goTo('key')">Kembali</button>
                    <button class="button button-primary" :disabled="isWorking || !apiKey.trim()">{{ isWorking ? 'Memeriksa key…' : 'Periksa dan simpan' }}</button>
                </div>
            </form>

            <form v-else class="space-y-4 text-sm" @submit.prevent="tryModel">
                <p>{{ guide.name }} terhubung, dan {{ models.length }} model siap dipilih. Kirim satu pesan pendek untuk memastikan modelnya menjawab. {{ guide.usage }}</p>
                <label class="block space-y-1">
                    <span class="font-medium">Model</span>
                    <select v-model="chosen" class="field" :disabled="isWorking" @change="answeredBy = ''">
                        <option value="" disabled>Pilih model</option>
                        <option v-for="model in models" :key="model.id" :value="model.id">{{ model.model }}</option>
                    </select>
                </label>
                <label class="flex items-start gap-2">
                    <!-- Pilihannya baru berlaku saat model dicoba, jadi hasil sebelumnya tidak boleh terlihat masih berlaku. -->
                    <input v-model="makeDefault" type="checkbox" class="mt-1" :disabled="isWorking" @change="answeredBy = ''" />
                    <span>
                        Jadikan model bawaan
                        <span class="block text-stone-600 dark:text-stone-400">Obrolan baru akan dikirim ke {{ guide.name }}, kecuali Anda memilih model lain.</span>
                    </span>
                </label>
                <p v-if="answeredBy" class="rounded-lg border border-teal-300 bg-teal-50 p-3 text-teal-900 dark:border-teal-900 dark:bg-teal-950 dark:text-teal-200" role="status">Siap dipakai. {{ answeredBy }} sudah menjawab.</p>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="button" :disabled="isWorking" @click="dialog.close()">{{ answeredBy ? 'Selesai' : 'Tutup' }}</button>
                    <Link v-if="answeredBy" href="/" class="button">Mulai mengobrol</Link>
                    <button class="button button-primary" :disabled="isWorking || chosen === ''">{{ isWorking ? 'Menunggu jawaban…' : answeredBy ? 'Coba lagi' : 'Coba' }}</button>
                </div>
            </form>

            <p v-if="problem" class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">
                {{ problem.message }}
                <a v-if="problem.helpUrl" :href="problem.helpUrl" target="_blank" rel="noopener noreferrer" class="font-medium underline">Buka halaman tagihan</a>
            </p>
        </div>
    </dialog>
</template>
