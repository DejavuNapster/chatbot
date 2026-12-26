/** Nama setiap tingkat effort, dari yang paling ringan. */
export const EFFORTS = {
    off: 'Langsung jawab',
    low: 'Rendah',
    medium: 'Sedang',
    high: 'Tinggi',
    xhigh: 'Ekstra',
    max: 'Maks',
};

const ORDER = Object.keys(EFFORTS);

/** Dipakai sebelum pengguna memilih. */
const USUAL = 'medium';

/** Pilihan "Berpikir" dari versi lama, yang masih tersimpan di browser dan di percakapan lama. */
const RENAMED = { on: 'max' };

const LOCAL_NOTES = {
    off: 'Paling cepat',
    low: 'Berpikir singkat',
    medium: 'Berpikir secukupnya',
    high: 'Berpikir lama',
    max: 'Berpikir tanpa batas',
};

/**
 * Satukan varian yang hanya berbeda effort, supaya tampil sebagai satu model. Setiap tingkatnya menyebutkan model yang dipakai.
 *
 * @returns {{ key: string, name: string, provider: string, isExtra: boolean, isLocal: boolean, modelId: number, levels: { effort: string, modelId: number }[] }[]}
 */
export function toFamilies(models) {
    const families = new Map();

    for (const { id, name, provider, is_extra: isExtra, is_local: isLocal = false, variant, efforts } of models) {
        const key = variant ? `${provider}/${name}` : `${provider}/${name}/${id}`;

        if (!families.has(key)) {
            families.set(key, { key, name, provider, isExtra, isLocal, modelId: id, levels: [] });
        }

        families.get(key).levels.push(...(variant ? [variant] : efforts).map((effort) => ({ effort, modelId: id })));
    }

    for (const { levels } of families.values()) {
        levels.sort((a, b) => ORDER.indexOf(a.effort) - ORDER.indexOf(b.effort));
    }

    return [...families.values()];
}

export function familyOf(families, modelId) {
    return families.find((family) => family.modelId === modelId || family.levels.some((level) => level.modelId === modelId)) ?? null;
}

/**
 * Tingkat yang dipakai: yang diminta kalau ada, atau yang biasa.
 *
 * @returns {{ effort: string|null, modelId: number }}
 */
export function levelOf(family, wanted) {
    const find = (effort) => family.levels.find((level) => level.effort === effort);

    return find(RENAMED[wanted] ?? wanted) ?? find(USUAL) ?? family.levels[0] ?? { effort: null, modelId: family.modelId };
}

/** Akibat memilih tingkat ini, atau kosong kalau tidak ada yang perlu dikatakan. */
export function effortNote(family, effort) {
    if (family.isLocal) {
        return LOCAL_NOTES[effort] ?? '';
    }

    return effort === 'max' ? 'Kuota lebih cepat habis' : '';
}
