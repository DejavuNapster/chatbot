import { expect, test } from 'vitest';
import { explain } from './memory';

const change = (values) => ({ id: 1, action: 'save', status: 'applied', text: 'Suka teh', before: null, memory_id: 5, local_only: false, can_undo: true, ...values });

test.each([
    ['tersimpan', {}, 'Diingat:', 'Suka teh', '', ['cancel', 'local']],
    ['diganti', { action: 'replace', before: 'Suka kopi' }, 'Diperbarui:', 'Suka teh', 'sebelumnya: Suka kopi', ['cancel', 'local']],
    ['sudah berubah lagi', { can_undo: false }, 'Diingat:', 'Suka teh', 'sudah diubah lagi', []],
    ['sudah dihapus', { can_undo: false, memory_id: null }, 'Diingat:', 'Suka teh', 'sudah dihapus', []],
    ['usulan menyimpan', { status: 'proposed', memory_id: null, can_undo: false }, 'Ingat ini?', 'Suka teh', '', ['accept', 'cancel']],
    ['usulan mengganti', { action: 'replace', status: 'proposed', before: 'Suka kopi', can_undo: false }, 'Ingat ini?', 'Suka teh', 'menggantikan: Suka kopi', ['accept', 'cancel']],
    ['usulan melupakan', { action: 'forget', status: 'proposed', text: null, before: 'Suka kopi', can_undo: false }, 'Lupakan ini?', 'Suka kopi', '', ['accept', 'cancel']],
    ['dilupakan', { action: 'forget', text: null, before: 'Suka kopi', memory_id: null, can_undo: false }, 'Dilupakan:', 'Suka kopi', '', []],
    ['tidak jadi disimpan', { status: 'cancelled', memory_id: null, can_undo: false }, 'Tidak disimpan:', 'Suka teh', '', []],
    ['tidak jadi diganti', { action: 'replace', status: 'cancelled', before: 'Suka kopi', can_undo: false }, 'Tetap diingat:', 'Suka kopi', '', []],
    ['tidak jadi dilupakan', { action: 'forget', status: 'cancelled', text: null, before: 'Suka kopi', can_undo: false }, 'Tetap diingat:', 'Suka kopi', '', []],
    ['penuh', { status: 'full', memory_id: null, can_undo: false }, 'Ingatan penuh, belum disimpan:', 'Suka teh', '', ['open']],
])('menjelaskan ingatan yang %s', (_, values, label, text, note, actions) => {
    const explained = explain(change(values));

    expect({ ...explained, actions: explained.actions.map(({ name }) => name) }).toEqual({ label, text, note, actions });
});

test('memberi nama tombol sesuai keadaannya', () => {
    const labels = (values) => explain(change(values)).actions.map(({ label }) => label);

    expect(labels({})).toEqual(['Batalkan', 'Hanya model lokal']);
    expect(labels({ local_only: true })).toEqual(['Batalkan', 'Izinkan model online']);
    expect(labels({ status: 'proposed' })).toEqual(['Simpan', 'Jangan']);
    expect(labels({ action: 'forget', status: 'proposed' })).toEqual(['Lupakan', 'Jangan']);
    expect(labels({ status: 'full' })).toEqual(['Buka Ingatan']);
});
