import { expect, test } from 'vitest';
import { matches } from './search';

test('semua kata harus ada, tanpa memperhatikan urutan dan huruf besar', () => {
    expect(matches('Sonnet claude', 'anthropic/claude-sonnet-4.5')).toBe(true);
    expect(matches('claude opus', 'anthropic/claude-sonnet-4.5')).toBe(false);
});

test('kata boleh tersebar di beberapa teks', () => {
    expect(matches('openrouter llama', 'meta/llama-4', 'OpenRouter')).toBe(true);
});

test('pencarian kosong cocok dengan semuanya', () => {
    expect(matches('   ', 'apa saja')).toBe(true);
});
