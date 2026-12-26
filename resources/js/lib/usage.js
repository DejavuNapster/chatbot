const PERIODS = { five_hour: 'Kuota 5 jam', seven_day: 'Kuota mingguan' };

/** Jumlah token yang mudah dibaca, misalnya "31 rb" atau "1 jt". */
export function formatTokens(tokens) {
    const [size, unit] = tokens >= 1_000_000 ? [tokens / 1_000_000, ' jt'] : tokens >= 1_000 ? [tokens / 1_000, ' rb'] : [tokens, ''];

    return size.toLocaleString('id-ID', { maximumFractionDigits: size < 10 && unit ? 1 : 0 }) + unit;
}

/**
 * @param {{ tokens: number, window: number|null, limit: number }} context
 * @returns {{ percent: number|null, isNearLimit: boolean, text: string }}
 */
export function describeContext({ tokens, window, limit }) {
    // Belum penuh tidak boleh terlihat penuh, dan yang sudah lewat tidak perlu lebih dari 100.
    const percent = window ? Math.min(100, Math.floor((tokens / window) * 100)) : null;

    return {
        percent,
        isNearLimit: tokens >= limit * 0.85,
        text: window ? `${formatTokens(tokens)} dari ${formatTokens(window)} token` : `${formatTokens(tokens)} token`,
    };
}

/**
 * @param {{ period: string|null, remaining: number, resets_at: number|null }} limit dari server, dengan waktu dalam detik Unix
 * @param {Date} now
 */
export function describeLimit({ period, remaining, resets_at: resetsAt }, now = new Date()) {
    const time = resetsAt === null ? null : new Date(resetsAt * 1000);
    const isToday = time?.toDateString() === now.toDateString();
    const date = isToday ? {} : { weekday: 'long', day: 'numeric', month: 'long' };

    return {
        label: PERIODS[period] ?? 'Kuota',
        // Dibulatkan ke bawah, supaya kuota yang hampir habis tidak terlihat masih ada.
        percent: Math.floor(remaining * 100),
        reset: time ? `Pulih ${isToday ? 'pukul ' : ''}${time.toLocaleString('id-ID', { ...date, hour: '2-digit', minute: '2-digit' })}` : 'Belum dipakai lagi',
    };
}
