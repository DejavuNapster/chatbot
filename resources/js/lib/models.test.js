import { describe, expect, it } from 'vitest';
import { familyOf, levelOf, toFamilies } from './models';

const model = (id, name, extra = {}) => ({ id, name, provider: 'Claude', is_extra: false, variant: null, efforts: [], ...extra });
const gemini = (id, name, variant) => model(id, name, { provider: 'Gemini', variant });

const families = toFamilies([
    model(1, 'Opus 5.6', { efforts: ['low', 'medium', 'high', 'max'] }),
    model(2, 'Haiku 4.5', { is_extra: true }),
    gemini(3, 'Gemini 4 Hydrogen', 'high'),
    gemini(4, 'Gemini Helium', 'low'),
    gemini(5, 'Gemini 4 Hydrogen', 'low'),
]);

describe('toFamilies', () => {
    it('menyatukan varian yang hanya berbeda effort', () => {
        expect(families.map(({ name }) => name)).toEqual(['Opus 5.6', 'Haiku 4.5', 'Gemini 4 Hydrogen', 'Gemini Helium']);
        expect(familyOf(families, 5).levels).toEqual([{ effort: 'low', modelId: 5 }, { effort: 'high', modelId: 3 }]);
        expect(familyOf(families, 1).levels.map(({ modelId }) => modelId)).toEqual([1, 1, 1, 1]);
    });

    it('tidak menyatukan dua model biasa yang kebetulan bernama sama', () => {
        expect(toFamilies([model(1, 'Sama'), model(2, 'Sama')])).toHaveLength(2);
    });

    it('mengenali model yang sudah tidak ada', () => {
        expect(familyOf(families, 99)).toBeNull();
    });
});

describe('levelOf', () => {
    const opus = familyOf(families, 1);

    it('memakai tingkat yang diminta, atau Sedang kalau tidak tersedia', () => {
        expect(levelOf(opus, 'max').effort).toBe('max');
        expect(levelOf(opus, 'xhigh').effort).toBe('medium');
        expect(levelOf(opus, null).effort).toBe('medium');
    });

    it('memilih varian yang sesuai', () => {
        expect(levelOf(familyOf(families, 3), 'high')).toEqual({ effort: 'high', modelId: 3 });
        expect(levelOf(familyOf(families, 3), null)).toEqual({ effort: 'low', modelId: 5 });
    });

    it('memilih Berpikir untuk model yang hanya bisa berpikir atau tidak', () => {
        const [local] = toFamilies([model(7, 'Lokal', { efforts: ['off', 'on'] })]);

        expect(levelOf(local, null).effort).toBe('on');
    });

    it('membiarkan model tanpa pilihan effort', () => {
        expect(levelOf(familyOf(families, 2), 'high')).toEqual({ effort: null, modelId: 2 });
    });
});
