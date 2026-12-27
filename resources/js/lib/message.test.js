import { describe, expect, it } from 'vitest';
import { deleteWarning, editWarning } from './message';

const applied = { status: 'applied', items: [{ status: 'done', can_undo: true }] };
const undone = { status: 'undone', items: [{ status: 'undone' }] };

const messages = (...answers) =>
    answers.flatMap((plans, index) => [
        { id: `tanya-${index}`, role: 'user' },
        { id: `jawab-${index}`, role: 'assistant', plans },
    ]);

describe('editWarning', () => {
    it('tidak bertanya kalau hanya jawabannya sendiri yang diganti', () => {
        expect(editWarning(messages([], []), 'tanya-1')).toBe('');
    });

    it('menyebut jumlah jawaban yang akan hilang', () => {
        expect(editWarning(messages([], [], []), 'tanya-1')).toBe('Pesan ini dan semua pesan sesudahnya akan diganti, termasuk 2 jawaban.');
    });

    it('memperingatkan perubahan file yang tidak bisa diurungkan lagi', () => {
        expect(editWarning(messages([applied], []), 'tanya-1')).toBe('');
        expect(editWarning(messages([], [undone]), 'tanya-1')).toBe('');
        expect(editWarning(messages([], [applied]), 'tanya-1')).toBe('Perubahan file dari jawabannya tetap ada, tetapi tidak bisa diurungkan lagi.');
        expect(editWarning(messages([], [applied]), 'tanya-0')).toBe(
            'Pesan ini dan semua pesan sesudahnya akan diganti, termasuk 2 jawaban. Perubahan file dari jawabannya tetap ada, tetapi tidak bisa diurungkan lagi.',
        );
    });
});

describe('deleteWarning', () => {
    it('hanya memeriksa pesan itu dan jawabannya', () => {
        expect(deleteWarning(messages([], [applied]), 'tanya-0')).toBe('Hapus pesan ini dan jawabannya?');
        expect(deleteWarning(messages([applied], []), 'tanya-0')).toBe('Hapus pesan ini dan jawabannya? Perubahan file dari jawabannya tetap ada, tetapi tidak bisa diurungkan lagi.');
    });

    it('tidak menyebut jawaban kalau pesannya belum dijawab', () => {
        expect(deleteWarning([{ id: 'a', role: 'user' }, ...messages([applied])], 'a')).toBe('Hapus pesan ini?');
    });
});
