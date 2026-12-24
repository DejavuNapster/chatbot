import { expect, test } from 'vitest';
import { toSafeHtml } from './markdown';

test('menampilkan format Markdown', () => {
    expect(toSafeHtml('**tebal** dan `kode`')).toContain('<strong>tebal</strong> dan <code>kode</code>');
});

test('membuang skrip dan tautan berbahaya', () => {
    const html = toSafeHtml('<script>alert(1)</script><a href="javascript:alert(1)">klik</a><p onclick="x()">halo</p>');

    expect(html).not.toMatch(/script|onclick/i);
    expect(html).toContain('halo');
});

test('tidak memuat gambar dari luar', () => {
    expect(toSafeHtml('![x](https://jahat.example/?data=rahasia)')).not.toContain('jahat.example');
});
