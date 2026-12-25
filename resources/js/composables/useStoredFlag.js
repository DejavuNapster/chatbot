import { ref, watch } from 'vue';

/** Pilihan ya atau tidak yang diingat browser ini. */
export function useStoredFlag(key) {
    const flag = ref(localStorage.getItem(key) === '1');

    watch(flag, (value) => localStorage.setItem(key, value ? '1' : '0'));

    return flag;
}
