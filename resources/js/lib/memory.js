/**
 * Kalimat dan tombol untuk satu perubahan ingatan yang tampil di bawah jawaban.
 *
 * @returns {{ label: string, text: string, note: string, actions: { name: string, label: string }[] }}
 */
export function explain(change) {
    const { action, status, text, before } = change;
    const isForgetting = action === 'forget';

    if (status === 'full') {
        return { label: 'Ingatan penuh, belum disimpan:', text, note: '', actions: [{ name: 'open', label: 'Buka Ingatan' }] };
    }

    if (status === 'cancelled') {
        return { label: before === null ? 'Tidak disimpan:' : 'Tetap diingat:', text: before ?? text, note: '', actions: [] };
    }

    if (status === 'proposed') {
        return {
            label: isForgetting ? 'Lupakan ini?' : 'Ingat ini?',
            text: isForgetting ? before : text,
            note: !isForgetting && before !== null ? `menggantikan: ${before}` : '',
            actions: [
                { name: 'accept', label: isForgetting ? 'Lupakan' : 'Simpan' },
                { name: 'cancel', label: 'Jangan' },
            ],
        };
    }

    if (isForgetting) {
        return { label: 'Dilupakan:', text: before, note: '', actions: [] };
    }

    const label = before === null ? 'Diingat:' : 'Diperbarui:';

    if (!change.can_undo) {
        return { label, text, note: change.memory_id === null ? 'sudah dihapus' : 'sudah diubah lagi', actions: [] };
    }

    return {
        label,
        text,
        note: before === null ? '' : `sebelumnya: ${before}`,
        actions: [
            { name: 'cancel', label: 'Batalkan' },
            { name: 'local', label: change.local_only ? 'Izinkan model online' : 'Hanya model lokal' },
        ],
    };
}
