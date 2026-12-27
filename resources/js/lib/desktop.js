import { STATES } from './browser';

const DOING = { klik: 'Klik', ketik: 'Ketik di', pilih: 'Pilih di', gulir: 'Gulir jendela', pintasan: 'Tekan' };

const DONE = { klik: 'Mengeklik', ketik: 'Mengetik di', pilih: 'Memilih di', gulir: 'Menggulir jendela', pintasan: 'Menekan' };

const quote = (label) => (label ? `"${label}"` : '(tanpa nama)');

function named(verb, { kind, label }) {
    if (kind === 'pintasan') {
        return `${verb} ${label}`;
    }

    return kind === 'gulir' ? verb : `${verb} ${quote(label)}`;
}

/**
 * Kartu untuk aplikasi atau tindakan yang menunggu pengguna.
 *
 * @returns {{ title: string, state: string, button: string, effect: string }}
 */
export function describeAppRequest(action) {
    const state = STATES[action.status] ?? 'sudah dikerjakan';

    if (action.asks === 'app') {
        return {
            title: { pending: `Izinkan AI memakai ${action.app_name}?`, declined: `Izin memakai ${action.app_name}`, cancelled: `Izin memakai ${action.app_name}` }[action.status] ?? `Membuka ${action.app_name}`,
            state,
            button: 'Izinkan di percakapan ini',
            effect: action.is_local
                ? 'AI bisa membaca, mengeklik, dan mengetik di aplikasi ini, hanya di percakapan ini. Kalau Anda berganti ke model online, izinnya ditanyakan lagi, tetapi jawaban yang sudah ditulis ikut terbaca. Kalau teksnya tidak cukup, jendelanya dibaca dari tangkapan layar.'
                : 'AI bisa membaca, mengeklik, dan mengetik di aplikasi ini, hanya di percakapan ini. Isi jendelanya dikirim ke penyedia model online ini. Kalau teksnya tidak cukup, tangkapan layar jendelanya juga dikirim.',
        };
    }

    return {
        title: named(DOING[action.kind], action),
        state,
        button: { klik: 'Klik', ketik: 'Ketik', pilih: 'Pilih', pintasan: 'Tekan' }[action.kind] ?? 'Lanjutkan',
        effect: 'Mungkin tidak bisa diurungkan.',
    };
}

/** Satu baris di daftar langkah. */
export function describeAppStep(action) {
    const text = action.kind === 'buka' ? `Membuka ${action.app_name}` : named(DONE[action.kind], action);

    return [
        text + (action.text ? `: ${quote(action.text)}` : '') + (action.sends ? ', lalu Enter' : ''),
        action.status === 'finished' ? action.asks && 'disetujui Anda' : STATES[action.status],
    ]
        .filter(Boolean)
        .join(' · ');
}
