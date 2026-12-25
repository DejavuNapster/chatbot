import { describe, expect, it } from 'vitest';
import { axisMaximum, foldModels, greeting } from './panel';

describe('greeting', () => {
    it.each([
        [3, 'Selamat malam'],
        [4, 'Selamat pagi'],
        [10, 'Selamat pagi'],
        [11, 'Selamat siang'],
        [15, 'Selamat sore'],
        [18, 'Selamat sore'],
        [19, 'Selamat malam'],
        [0, 'Selamat malam'],
    ])('jam %i disapa %s', (hour, expected) => {
        expect(greeting(hour)).toBe(expected);
    });
});

describe('axisMaximum', () => {
    it.each([
        [[], 2],
        [[0, 0], 2],
        [[3], 4],
        [[9], 10],
        [[10], 20],
        [[12, 4], 20],
        [[61], 80],
        [[100], 200],
        [[950], 1000],
    ])('batas untuk %j adalah %i', (values, expected) => {
        expect(axisMaximum(values)).toBe(expected);
    });
});

describe('foldModels', () => {
    const models = [9, 7, 5, 3, 2, 1, 1].map((answers, index) => ({ name: `m${index}`, answers }));

    it('membiarkan daftar yang pendek', () => {
        expect(foldModels(models.slice(0, 6))).toHaveLength(6);
    });

    it('menggabungkan model yang jarang dipakai tanpa mengubah jumlahnya', () => {
        const rows = foldModels(models);

        expect(rows).toHaveLength(6);
        expect(rows.at(-1)).toEqual({ name: '2 model lainnya', answers: 2 });
        expect(rows.reduce((sum, { answers }) => sum + answers, 0)).toBe(28);
    });
});
