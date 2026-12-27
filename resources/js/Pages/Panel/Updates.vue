<script setup>
import { router, usePage } from '@inertiajs/vue3';
import { ref } from 'vue';
import PanelLayout from '../../Components/PanelLayout.vue';
import UpdateDetails from '../../Components/UpdateDetails.vue';
import { post } from '../../lib/http';
import { formatTime } from '../../lib/panel';

defineProps({
    version: { type: String, required: true },
    checkedAt: { type: String, default: null },
});

const page = usePage();
const isChecking = ref(false);
const problem = ref('');

async function check() {
    isChecking.value = true;
    problem.value = '';

    try {
        await post('/panel/updates/check');
    } catch (error) {
        problem.value = error.message;
    }

    router.reload({ onFinish: () => (isChecking.value = false) });
}
</script>

<template>
    <PanelLayout title="Pembaruan" description="Versi baru diperiksa sekali sehari di GitHub, dan hanya dipasang setelah Anda menekan tombolnya.">
        <section class="panel-card" aria-labelledby="judul-versi">
            <div class="flex flex-wrap items-center gap-3">
                <div class="min-w-0 flex-1 basis-56">
                    <h2 id="judul-versi" class="font-semibold">Versi {{ version }}</h2>
                    <p class="text-sm text-stone-600 dark:text-stone-400" role="status">
                        {{ page.props.update.release ? 'Ada versi yang lebih baru.' : checkedAt ? 'Belum ada versi yang lebih baru.' : 'Belum pernah diperiksa.' }}
                        <template v-if="checkedAt">Terakhir diperiksa {{ formatTime(checkedAt) }}.</template>
                    </p>
                </div>
                <button type="button" class="button" :disabled="isChecking" @click="check">{{ isChecking ? 'Memeriksa…' : 'Periksa sekarang' }}</button>
            </div>
            <p v-if="problem" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ problem }}</p>
        </section>

        <section v-if="page.props.update.release" class="panel-card" aria-labelledby="judul-baru">
            <h2 id="judul-baru" class="font-semibold">Versi {{ page.props.update.release.version }} tersedia</h2>
            <UpdateDetails :release="page.props.update.release" :can-install="page.props.update.can_install" />
        </section>
    </PanelLayout>
</template>
