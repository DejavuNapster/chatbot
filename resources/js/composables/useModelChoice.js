import { computed, reactive, ref } from 'vue';
import { familyOf, levelOf, toFamilies } from '../lib/models';

const KEY = 'effort-per-model';

/** Model dan effort yang dipilih. Effort terakhir setiap model diingat browser ini. */
export function useModelChoice(props) {
    const remembered = reactive(JSON.parse(localStorage.getItem(KEY) ?? '{}'));
    const families = computed(() => toFamilies(props.models));

    const modelId = ref(props.selectedModelId);
    const family = computed(() => familyOf(families.value, modelId.value));

    // Percakapan lama dibuka dengan effort yang terakhir dipakainya.
    const own = props.models.find(({ id }) => id === modelId.value)?.variant ?? props.selectedEffort;
    const wanted = ref(props.conversation || !remembered[family.value?.key] ? own : null);

    const level = computed(() => (family.value ? levelOf(family.value, wanted.value ?? remembered[family.value.key]) : null));
    const model = computed(() => props.models.find(({ id }) => id === level.value?.modelId) ?? null);

    function chooseFamily(chosen) {
        wanted.value = null;
        modelId.value = chosen.modelId;
    }

    function chooseEffort(effort) {
        wanted.value = effort;
        remembered[family.value.key] = effort;
        localStorage.setItem(KEY, JSON.stringify(remembered));
    }

    /** Untuk varian, effort-nya sudah tertulis di nama modelnya. */
    const payload = computed(() => ({ model_id: model.value?.id ?? null, effort: model.value?.variant ? null : (level.value?.effort ?? null) }));

    return { families, family, effort: computed(() => level.value?.effort ?? null), model, payload, chooseFamily, chooseEffort };
}
