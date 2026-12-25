import { describe, expect, it } from 'vitest';
import { availableGuides } from './connect';

describe('availableGuides', () => {
    it('menawarkan Gemini dan Claude kalau keduanya belum ada', () => {
        expect(availableGuides([{ driver: 'openai-compatible' }]).map(({ name }) => name)).toEqual(['Gemini', 'Claude']);
    });

    it('tidak menawarkan penyedia yang sudah ada', () => {
        expect(availableGuides([{ driver: 'anthropic' }]).map(({ name }) => name)).toEqual(['Gemini']);
        expect(availableGuides([{ driver: 'anthropic' }, { driver: 'gemini' }])).toEqual([]);
    });
});
