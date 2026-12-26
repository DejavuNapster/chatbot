import { describe, expect, it } from 'vitest';
import { thoughtLabel } from './thought';

describe('thoughtLabel', () => {
    it('menyebutkan lamanya', () => {
        expect(thoughtLabel({ text: 'a', seconds: 12 })).toBe('Berpikir selama 12 detik');
        expect(thoughtLabel({ text: 'a', seconds: 65 })).toBe('Berpikir selama 1 menit 5 detik');
        expect(thoughtLabel({ text: 'a', seconds: 120 })).toBe('Berpikir selama 2 menit');
    });

    it('mengenali jawaban lama yang lamanya tidak tercatat', () => {
        expect(thoughtLabel({ text: 'a', seconds: null })).toBe('Proses berpikir');
    });

    it('mengatakan kalau belum selesai', () => {
        expect(thoughtLabel({ text: 'a', seconds: 4, isActive: true })).toBe('Sedang berpikir…');
    });
});
