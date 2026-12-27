const DOING = { klik: 'Klik', ketik: 'Ketik di', pilih: 'Pilih di', gulir: 'Gulir halaman', kembali: 'Kembali ke halaman sebelumnya' };

const DONE = { klik: 'Mengeklik', ketik: 'Mengetik di', pilih: 'Memilih di', gulir: 'Menggulir halaman', kembali: 'Kembali ke halaman sebelumnya' };

export const STATES = {
    pending: 'menunggu Anda',
    running: 'sedang dikerjakan',
    stopped: 'dihentikan',
    interrupted: 'terhenti, aplikasinya mati',
    failed: 'tidak berhasil',
    declined: 'ditolak',
    cancelled: 'tidak jadi dikerjakan',
};

const quote = (label) => (label ? `"${label}"` : '(tanpa nama)');

const named = (verb, { kind, label }) => (['klik', 'ketik', 'pilih'].includes(kind) ? `${verb} ${quote(label)}` : verb);

/** Alamat situs dari sebuah tautan atau formulir, atau kosong kalau bukan alamat web. */
export function siteOf(url) {
    try {
        const { protocol, hostname } = new URL(url);

        return ['http:', 'https:'].includes(protocol) ? hostname.replace(/^www\./, '') : '';
    } catch {
        return '';
    }
}

/**
 * Kartu untuk situs atau tindakan yang menunggu pengguna.
 *
 * @returns {{ title: string, state: string, button: string, effect: string }}
 */
export function describeRequest(action) {
    const state = STATES[action.status] ?? 'sudah dikerjakan';

    if (action.asks === 'site') {
        return {
            title: { pending: `Izinkan AI memakai ${action.site}?`, declined: `Izin memakai ${action.site}`, cancelled: `Izin memakai ${action.site}` }[action.status] ?? `Membuka ${action.site}`,
            state,
            button: 'Izinkan di percakapan ini',
            effect: action.is_local
                ? 'AI bisa membaca dan mengeklik di situs ini, hanya di percakapan ini. Kalau Anda berganti ke model online, izinnya ditanyakan lagi, tetapi jawaban yang sudah ditulis ikut terbaca.'
                : 'AI bisa membaca dan mengeklik di situs ini, hanya di percakapan ini. Isi halamannya dikirim ke penyedia model online ini.',
        };
    }

    return {
        title: action.kind === 'buka' ? `Buka ${action.site}` : named(DOING[action.kind], action),
        state: action.status === 'finished' ? 'sudah dikerjakan' : state,
        button: { buka: 'Buka', klik: 'Klik', ketik: 'Ketik' }[action.kind] ?? 'Lanjutkan',
        effect: 'Tidak bisa diurungkan dari aplikasi ini.',
    };
}

/** Satu baris di daftar langkah. */
export function describeStep(action) {
    const text = action.kind === 'buka' ? `Membuka ${action.url}` : named(DONE[action.kind], action);

    return [
        text + (action.text ? `: ${quote(action.text)}` : '') + (action.sends ? ', lalu Enter' : ''),
        action.status === 'finished' ? action.asks && 'disetujui Anda' : STATES[action.status],
    ]
        .filter(Boolean)
        .join(' · ');
}

/** Yang ditanyakan tampil sebagai kartu sampai selesai dikerjakan. Sisanya digabung menjadi daftar langkah. */
export function splitActions(actions = []) {
    const isStep = ({ asks, status }) => asks === null || status === 'finished';

    return { cards: actions.filter((action) => !isStep(action)), steps: actions.filter(isStep) };
}
