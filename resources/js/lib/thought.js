/**
 * @param {{ text: string, seconds: number|null, isActive?: boolean }} thinking
 */
export function thoughtLabel({ seconds, isActive = false }) {
    if (isActive) {
        return 'Sedang berpikir…';
    }

    if (!seconds) {
        return 'Proses berpikir';
    }

    const minutes = Math.floor(seconds / 60);

    return `Berpikir selama ${[minutes && `${minutes} menit`, seconds % 60 && `${seconds % 60} detik`].filter(Boolean).join(' ')}`;
}
