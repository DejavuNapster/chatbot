import { formatSize } from './plan';

/** Keterangan selama pemasang versi baru diunduh. */
export function downloadText(received, size) {
    if (received === 0) {
        return 'Menghubungi GitHub…';
    }

    return received < size ? `${formatSize(received)} dari ${formatSize(size)}` : 'Memeriksa isi filenya…';
}
