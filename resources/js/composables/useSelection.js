import { router } from '@inertiajs/vue3';
import { computed, reactive, ref, watch } from 'vue';

/** Centang di daftar panel, dengan penghapusan yang meminta konfirmasi. */
export function useSelection(url, visibleIds) {
    const chosen = ref([]);
    const isConfirming = ref(false);
    const isDeleting = ref(false);

    const areAllChosen = computed(() => visibleIds().length > 0 && chosen.value.length === visibleIds().length);

    // Yang tidak lagi terlihat tidak boleh ikut terhapus.
    watch(visibleIds, (ids) => (chosen.value = chosen.value.filter((id) => ids.includes(id))));
    watch(chosen, () => (isConfirming.value = false));

    function toggleAll() {
        chosen.value = areAllChosen.value ? [] : [...visibleIds()];
    }

    function destroy() {
        router.delete(url, {
            data: { ids: chosen.value },
            preserveScroll: true,
            onStart: () => (isDeleting.value = true),
            onSuccess: () => (chosen.value = []),
            onFinish: () => (isDeleting.value = false),
        });
    }

    return reactive({ chosen, isConfirming, isDeleting, areAllChosen, toggleAll, destroy });
}
