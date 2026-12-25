import { describe, expect, it } from 'vitest';
import { availableGuides, describeUsage, guideButtons, keyGuideFor, signedInAs, signInState } from './connect';

const labels = (guides) => guides.map(({ button, name }) => button ?? name);
const available = (...drivers) => availableGuides(drivers.map((driver) => ({ driver })));

describe('availableGuides', () => {
    it('menawarkan semua panduan kalau belum ada yang terhubung', () => {
        expect(labels(available('openai-compatible'))).toEqual(['Claude', 'Gemini', 'Gemini dengan API key', 'Claude dengan API key']);
    });

    it('tidak menawarkan penyedia yang sudah ada', () => {
        expect(labels(available('anthropic'))).toEqual(['Claude', 'Gemini', 'Gemini dengan API key']);
        expect(available('anthropic', 'gemini', 'claude-subscription', 'gemini-subscription')).toEqual([]);
    });
});

describe('guideButtons', () => {
    const buttons = (...drivers) => labels(guideButtons(available(...drivers)));

    it('mendahulukan langganan', () => {
        expect(buttons()).toEqual(['Claude', 'Gemini']);
        expect(buttons('anthropic', 'gemini')).toEqual(['Claude', 'Gemini']);
    });

    it('menawarkan API key setelah langganannya terhubung', () => {
        expect(buttons('claude-subscription')).toEqual(['Gemini', 'Claude dengan API key']);
        expect(buttons('gemini-subscription')).toEqual(['Claude', 'Gemini dengan API key']);
    });
});

describe('keyGuideFor', () => {
    it('hanya memberi panduan API key dari penyedia yang sama', () => {
        const guides = available();

        expect(guides.map((guide) => keyGuideFor(guide, guides)?.driver ?? null)).toEqual(['anthropic', 'gemini', null, null]);
        expect(keyGuideFor(guides[1], available('gemini'))).toBeNull();
    });
});

describe('describeUsage', () => {
    it('menyebutkan sisa jatah dan waktu pulihnya', () => {
        const resetsAt = new Date(2027, 0, 1, 17, 5).getTime() / 1000;

        expect(describeUsage({ remaining: 0.929, resets_at: resetsAt })).toMatch(/^Sisa jatah 92%, pulih Jumat, 1 Januari.*17[.:]05\.$/);
        expect(describeUsage(null)).toBe('Sisa jatah belum bisa diperiksa.');
    });
});

describe('signInState', () => {
    const status = { installed: true, signed_in: false, other_account: false, plan: null };

    it('membedakan keadaan program resminya', () => {
        expect(signInState(null)).toBeNull();
        expect(signInState({ ...status, installed: false })).toBe('missing');
        expect(signInState(status)).toBe('signed-out');
        expect(signInState({ ...status, other_account: true })).toBe('other-account');
        expect(signInState({ ...status, signed_in: true })).toBe('ready');
    });
});

describe('signedInAs', () => {
    it('menulis nama paket kalau diketahui', () => {
        expect(signedInAs('claude-subscription', 'pro')).toBe('Sudah login dengan langganan Claude Pro.');
        expect(signedInAs('claude-subscription', null)).toBe('Sudah login dengan langganan Claude.');
        expect(signedInAs('gemini-subscription', null)).toBe('Sudah login dengan akun Google.');
    });
});
