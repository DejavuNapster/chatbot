import { expect, test } from 'vitest';
import { formatSize, groupItems, outcomeOf } from './plan';

let nextId = 1;
const item = (values) => ({ id: nextId++, action: 'move', source: null, target: null, size: 10, file_count: null, diff: null, is_new: false, status: 'pending', note: null, can_undo: true, ...values });

test.each([
    [0, '0 B'],
    [1023, '1.023 B'],
    [1024, '1 KB'],
    [1_600_000, '1,5 MB'],
    [3 * 1024 ** 3, '3 GB'],
])('menulis ukuran %d', (bytes, text) => {
    expect(formatSize(bytes)).toBe(text);
});

test('mengelompokkan perubahan menurut tujuan, dan penghapusan paling awal', () => {
    const groups = groupItems([
        item({ source: 'Unduhan/a.pdf', target: 'Unduhan/PDF/a.pdf' }),
        item({ action: 'delete', source: 'Unduhan/a.exe', size: 2048 }),
        item({ action: 'delete', source: 'Unduhan/Lama', size: 0, file_count: 3 }),
        item({ source: 'Unduhan/Sub/b.pdf', target: 'Unduhan/PDF/c.pdf' }),
        item({ source: 'Unduhan/x.jpg', target: 'Unduhan/y.jpg' }),
        item({ action: 'copy', source: 'Unduhan/z.jpg', target: 'Foto/z.jpg' }),
        item({ action: 'make_folder', target: 'Unduhan/Baru' }),
        item({ action: 'write', target: 'Unduhan/a.md' }),
        item({ action: 'write', target: 'Unduhan/b.md', is_new: true }),
    ]);

    expect(groups.map(({ title, isDeletion, entries }) => [title, isDeletion, entries.map(({ label, detail }) => `${label}|${detail}`)])).toEqual([
        ['Hapus ke Recycle Bin', true, ['Unduhan/a.exe|2 KB', 'Unduhan/Lama|folder berisi 3 file, 0 B']],
        ['Pindahkan ke Unduhan/PDF', false, ['Unduhan/a.pdf|', 'Unduhan/Sub/b.pdf → c.pdf|']],
        ['Ganti nama di Unduhan', false, ['x.jpg → y.jpg|']],
        ['Salin ke Foto', false, ['Unduhan/z.jpg|']],
        ['Buat folder', false, ['Unduhan/Baru|']],
        ['Tulis file teks', false, ['Unduhan/a.md|mengubah isinya', 'Unduhan/b.md|file baru']],
    ]);
});

test('meringkas hasil rencana yang sudah dijalankan', () => {
    const items = [
        item({ source: 'a', status: 'done' }),
        item({ source: 'b', status: 'done' }),
        item({ source: 'c', status: 'skipped', note: 'tidak dipilih' }),
        item({ source: 'd', status: 'failed', note: 'sedang dipakai program lain' }),
        item({ target: 'e', status: 'blocked', note: 'sudah ada' }),
    ];

    const { summary, problems, canUndo } = outcomeOf({ status: 'applied', items });

    expect(summary).toBe('2 selesai, 1 dilewati, 1 gagal, 1 tidak bisa dijalankan');
    expect(problems.map(({ text }) => text)).toEqual(['c: tidak dipilih', 'd: sedang dipakai program lain', 'e: sudah ada']);
    expect(canUndo).toBe(true);
    expect(outcomeOf({ status: 'applied', items: items.map((done) => ({ ...done, can_undo: false })) }).canUndo).toBe(false);
    expect(outcomeOf({ status: 'applied', items: items.slice(2) }).canUndo).toBe(false);
});

test('meringkas rencana yang diurungkan', () => {
    const items = [
        item({ source: 'a', status: 'undone' }),
        item({ source: 'b', status: 'done', note: 'sudah dipindahkan atau dihapus' }),
        item({ source: 'c', status: 'skipped', note: 'tidak dipilih' }),
    ];

    const { summary, problems, canUndo } = outcomeOf({ status: 'undone', items });

    expect(summary).toBe('1 dikembalikan, 1 tidak bisa dikembalikan');
    expect(problems.map(({ text }) => text)).toEqual(['b: sudah dipindahkan atau dihapus']);
    expect(canUndo).toBe(false);
});
