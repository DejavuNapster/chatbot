import { describe, expect, it } from 'vitest';
import { describeContext, describeLimit, formatTokens } from './usage';

describe('formatTokens', () => {
    it('meringkas angka besar', () => {
        expect([950, 1_540, 31_400, 200_000, 1_048_576].map(formatTokens)).toEqual(['950', '1,5 rb', '31 rb', '200 rb', '1 jt']);
    });
});

describe('describeContext', () => {
    it('menghitung bagian yang terpakai', () => {
        expect(describeContext({ tokens: 50_000, window: 200_000, limit: 160_000 })).toEqual({ percent: 25, isNearLimit: false, text: '50 rb dari 200 rb token' });
        expect(describeContext({ tokens: 150_000, window: 200_000, limit: 160_000 }).isNearLimit).toBe(true);
        expect(describeContext({ tokens: 9_000, window: 8_000, limit: 6_400 }).percent).toBe(100);
    });

    it('hanya menyebut jumlah token kalau ukuran konteksnya tidak diketahui', () => {
        expect(describeContext({ tokens: 5_000, window: null, limit: 200_000 })).toEqual({ percent: null, isNearLimit: false, text: '5 rb token' });
    });
});

describe('describeLimit', () => {
    const now = new Date(2027, 0, 1, 9, 0);
    const at = (...parts) => new Date(...parts).getTime() / 1000;

    it('menyebutkan kuota yang tersisa dan waktu pulihnya', () => {
        const today = describeLimit({ period: 'five_hour', remaining: 0.929, resets_at: at(2027, 0, 1, 13, 5) }, now);
        const later = describeLimit({ period: 'seven_day', remaining: 0, resets_at: at(2027, 0, 4, 17, 5) }, now);

        expect([today.label, today.percent]).toEqual(['Kuota 5 jam', 92]);
        expect(today.reset).toMatch(/^Pulih pukul 13[.:]05$/);
        expect([later.label, later.percent]).toEqual(['Kuota mingguan', 0]);
        expect(later.reset).toMatch(/^Pulih Senin, 4 Januari.*17[.:]05$/);
    });

    it('menerima batas tanpa nama dan yang sudah pulih', () => {
        expect(describeLimit({ period: null, remaining: 1, resets_at: null }, now)).toEqual({ label: 'Kuota', percent: 100, reset: 'Belum dipakai lagi' });
    });
});
