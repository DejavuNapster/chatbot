import { expect, it } from 'vitest';
import { downloadText } from './update';

it('menjelaskan kemajuan unduhan', () => {
    const size = 45 * 1024 ** 2;

    expect(downloadText(0, size)).toBe('Menghubungi GitHub…');
    expect(downloadText(12.5 * 1024 ** 2, size)).toBe('12,5 MB dari 45 MB');
    expect(downloadText(size, size)).toBe('Memeriksa isi filenya…');
});
