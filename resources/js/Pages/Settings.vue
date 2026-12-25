<script setup>
import { computed, ref } from 'vue';
import ConnectWizard from '../Components/ConnectWizard.vue';
import PanelLayout from '../Components/PanelLayout.vue';
import ProviderCard from '../Components/ProviderCard.vue';
import ProviderForm from '../Components/ProviderForm.vue';
import { availableGuides, guideButtons, keyGuideFor } from '../lib/connect';

const props = defineProps({
    providers: { type: Array, required: true },
    drivers: { type: Array, required: true },
});

const isAdding = ref(props.providers.length === 0);
const connecting = ref(null);
const guides = computed(() => availableGuides(props.providers));
</script>

<template>
    <PanelLayout title="Model" description="Langganan, API key, dan model lokal yang bisa dipakai di obrolan.">
        <template #actions>
            <button v-if="!isAdding" type="button" class="button button-primary" @click="isAdding = true">Tambah provider</button>
        </template>

        <section v-if="guides.length" class="flex flex-wrap items-center gap-3 rounded-xl border border-stone-200 bg-white p-5 dark:border-stone-800 dark:bg-stone-900" aria-labelledby="judul-hubungkan">
            <div class="min-w-60 flex-1">
                <h2 id="judul-hubungkan" class="font-semibold">Pakai model online</h2>
                <p class="text-sm text-stone-600 dark:text-stone-400">Panduan langkah demi langkah, dari login atau membuat API key sampai model menjawab.</p>
            </div>
            <button v-for="guide in guideButtons(guides)" :key="guide.driver" type="button" class="button" @click="connecting = guide">Hubungkan {{ guide.button ?? guide.name }}</button>
        </section>
        <ConnectWizard
            v-if="connecting"
            :guide="connecting"
            :key-guide="keyGuideFor(connecting, guides)"
            @close="connecting = null"
        />

        <section v-if="isAdding" class="rounded-xl border border-stone-200 bg-white p-5 dark:border-stone-800 dark:bg-stone-900">
            <ProviderForm :drivers="drivers" @saved="isAdding = false" @cancel="isAdding = false" />
        </section>

        <ProviderCard v-for="provider in providers" :key="provider.id" :provider="provider" :drivers="drivers" />

        <p class="text-sm text-stone-500">Pesan dan file dikirim ke penyedia model yang Anda pilih. Hanya model lokal yang membuat data tetap berada di PC ini.</p>
    </PanelLayout>
</template>
