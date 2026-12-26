import { outcomeOf } from './plan';

const LOSES_UNDO = 'Perubahan file dari jawabannya tetap ada, tetapi tidak bisa diurungkan lagi.';

/** Pesan ini dan semua pesan sesudahnya. */
const startingAt = (messages, id) => messages.slice(messages.findIndex((message) => message.id === id));

/** Pesan ini dan jawabannya, sampai pesan pengguna berikutnya. */
function turnOf(messages, id) {
    const later = startingAt(messages, id);
    const next = later.findIndex(({ role }, index) => index > 0 && role === 'user');

    return next === -1 ? later : later.slice(0, next);
}

const canUndo = (messages) => messages.some(({ plans }) => plans?.some((plan) => outcomeOf(plan).canUndo));
const answersIn = (messages) => messages.filter(({ role }) => role === 'assistant').length;

/** Jumlah pesan yang diganti kalau pesan ini diedit. */
export const replacedBy = (messages, id) => startingAt(messages, id).length;

/** @returns {string} kosong kalau yang hilang hanya jawaban pesan itu sendiri */
export function editWarning(messages, id) {
    const lost = startingAt(messages, id);
    const answers = answersIn(lost);

    return [answers > 1 && `Pesan ini dan semua pesan sesudahnya akan diganti, termasuk ${answers} jawaban.`, canUndo(lost) && LOSES_UNDO].filter(Boolean).join(' ');
}

export function deleteWarning(messages, id) {
    const lost = turnOf(messages, id);

    return [answersIn(lost) ? 'Hapus pesan ini dan jawabannya?' : 'Hapus pesan ini?', canUndo(lost) && LOSES_UNDO].filter(Boolean).join(' ');
}
