import { describe, expect, it } from 'vitest';
import { availableGuides, guideButtons, planName, signInState } from './connect';

const labels = (guides) => guides.map(({ button, name }) => button ?? name);

describe('availableGuides', () => {
    it('menawarkan semua panduan kalau belum ada yang terhubung', () => {
        expect(labels(availableGuides([{ driver: 'openai-compatible' }]))).toEqual(['Claude', 'Gemini', 'Claude dengan API key']);
    });

    it('tidak menawarkan penyedia yang sudah ada', () => {
        expect(labels(availableGuides([{ driver: 'anthropic' }]))).toEqual(['Claude', 'Gemini']);
        expect(availableGuides([{ driver: 'anthropic' }, { driver: 'gemini' }, { driver: 'claude-subscription' }])).toEqual([]);
    });
});

describe('guideButtons', () => {
    const buttons = (...drivers) => labels(guideButtons(availableGuides(drivers.map((driver) => ({ driver })))));

    it('mendahulukan langganan Claude', () => {
        expect(buttons()).toEqual(['Claude', 'Gemini']);
        expect(buttons('anthropic')).toEqual(['Claude', 'Gemini']);
    });

    it('menawarkan API key Claude setelah langganannya terhubung', () => {
        expect(buttons('claude-subscription')).toEqual(['Gemini', 'Claude dengan API key']);
    });
});

describe('signInState', () => {
    const status = { installed: true, signed_in: false, other_account: false, plan: null };

    it('membedakan keadaan Claude Code', () => {
        expect(signInState(null)).toBeNull();
        expect(signInState({ ...status, installed: false })).toBe('missing');
        expect(signInState(status)).toBe('signed-out');
        expect(signInState({ ...status, other_account: true })).toBe('other-account');
        expect(signInState({ ...status, signed_in: true })).toBe('ready');
    });
});

describe('planName', () => {
    it('menulis nama paket', () => {
        expect(planName('pro')).toBe('Claude Pro');
        expect(planName(null)).toBe('Claude');
    });
});
