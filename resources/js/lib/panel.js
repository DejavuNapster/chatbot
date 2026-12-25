/** Sapaan menurut jam di PC ini. */
export function greeting(hour) {
    if (hour >= 4 && hour < 11) {
        return 'Selamat pagi';
    }

    if (hour >= 11 && hour < 15) {
        return 'Selamat siang';
    }

    return hour >= 15 && hour < 19 ? 'Selamat sore' : 'Selamat malam';
}

/** Batas atas sumbu grafik yang bulat dan bisa dibagi dua, minimal 2. */
export function axisMaximum(values) {
    const highest = Math.max(2, ...values);
    const unit = 10 ** Math.floor(Math.log10(highest));

    return [2, 4, 6, 8, 10].map((step) => step * unit).find((step) => step >= highest);
}

/** Model yang jarang dipakai digabung, supaya daftarnya tetap pendek. */
export function foldModels(models, limit = 6) {
    if (models.length <= limit) {
        return models;
    }

    const rest = models.slice(limit - 1);

    return [...models.slice(0, limit - 1), { name: `${rest.length} model lainnya`, answers: rest.reduce((sum, { answers }) => sum + answers, 0) }];
}

export const formatDay = (date, options = { day: 'numeric', month: 'short' }) => new Date(`${date}T00:00`).toLocaleDateString('id-ID', options);

export const formatTime = (iso) => new Date(iso).toLocaleString('id-ID', { day: 'numeric', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
