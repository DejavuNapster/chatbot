/** Huruf yang tidak terlihat, menyerupai spasi, atau membalik arah tulisan. Baris baru dan tab memang biasa dipakai. */
const HIDDEN = /((?![\n\t])[\p{Cc}\p{Cf}\p{Cn}\p{Co}\p{Cs}\p{Zl}\p{Zp}\p{Default_Ignorable_Code_Point}]|(?! )\p{Zs})/u;

/**
 * Pisahkan huruf tersembunyi dari sebuah teks, supaya perintah yang tampil tidak bisa menyamar.
 *
 * @returns {{ text: string, isCode: boolean }[]}
 */
export function reveal(text) {
    return text
        .split(HIDDEN)
        .map((part, index) => (index % 2 === 1 ? { text: `U+${part.codePointAt(0).toString(16).toUpperCase().padStart(4, '0')}`, isCode: true } : { text: part, isCode: false }))
        .filter(({ text: part }) => part !== '');
}

export const isRunning = ({ status }) => status === 'running' || status === 'stopping';

const STATES = {
    pending: ['Perintah PowerShell', 'belum dijalankan'],
    running: ['Menjalankan perintah…'],
    stopping: ['Menghentikan perintah…'],
    finished: ['Perintah selesai'],
    stopped: ['Perintah dihentikan'],
    timed_out: ['Perintah dihentikan', 'melewati batas waktu'],
    overflowed: ['Perintah dihentikan', 'hasilnya terlalu banyak'],
    interrupted: ['Perintah terhenti', 'aplikasinya mati saat perintah berjalan'],
    failed: ['Perintah gagal dimulai'],
    declined: ['Perintah tidak dijalankan'],
    cancelled: ['Perintah tidak dijalankan'],
};

const NEVER_RAN = ['pending', 'declined', 'cancelled'];

/**
 * @returns {{ title: string, detail: string, hasOutput: boolean, sharing: string }}
 */
export function describeCommand(command) {
    const [title, detail = ''] = STATES[command.status];
    const hasOutput = !NEVER_RAN.includes(command.status);

    return {
        title,
        detail: command.exit_code ? `kode keluar ${command.exit_code}, mungkin ada yang gagal` : detail,
        hasOutput,
        sharing: hasOutput && !isRunning(command) && !command.is_local ? sharingOf(command) : '',
    };
}

function sharingOf({ awaits_sharing: awaitsSharing, is_shared: isShared }) {
    if (awaitsSharing) {
        return 'Model belum menerima hasil ini. Periksa dulu isinya.';
    }

    return isShared ? 'Hasil ini dikirim ke model.' : 'Hasil ini tidak dikirim ke model.';
}
