const STATES = {
    pending: 'menunggu Anda',
    granted: 'diizinkan',
    declined: 'ditolak',
    cancelled: 'tidak jadi diberikan',
};

const KINDS = {
    perintah: ({ is_local: isLocal }) => ({
        title: 'Izin menjalankan perintah PowerShell',
        effect: `Berlaku di semua percakapan untuk ${isLocal ? 'model lokal' : 'semua model, termasuk model online'}. Belum ada yang dijalankan: setiap perintah tetap Anda setujui satu per satu.`,
    }),
    kondisi_pc: ({ is_local: isLocal }) => ({
        title: 'Izin melihat kondisi PC',
        effect: `Isi disk, memori, prosesor, kartu grafis, dan nama program yang berjalan. Berlaku di semua percakapan${isLocal ? ' untuk model lokal.' : ', dan ikut terkirim ke penyedia model online.'}`,
    }),
    folder: () => ({
        title: 'Izin membuka folder',
        effect: 'Anda yang memilih foldernya dan menentukan apa yang boleh dilakukan di sana.',
    }),
    ubah_folder: ({ folder }) => ({
        title: `Izin mengubah isi folder ${folder?.name ?? ''}`.trim(),
        effect: 'Di mode Manual, setiap perubahan tetap menunggu persetujuan Anda. Di mode Otomatis, perubahan yang bisa diurungkan langsung dijalankan.',
    }),
};

const buttonFor = ({ kind, is_local: isLocal }) => {
    if (kind === 'folder') {
        return 'Pilih folder';
    }

    return kind === 'ubah_folder' ? 'Izinkan' : `Izinkan untuk ${isLocal ? 'model lokal' : 'semua model'}`;
};

/**
 * @returns {{ title: string, effect: string, state: string, button: string }}
 */
export const describePermission = (request) => ({ ...KINDS[request.kind](request), state: STATES[request.status], button: buttonFor(request) });
