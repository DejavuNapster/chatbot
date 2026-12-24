/** Benar kalau semua kata yang dicari ada di dalam teks, tanpa memperhatikan urutan dan huruf besar. */
export function matches(search, ...texts) {
    const text = texts.join(' ').toLowerCase();

    return search
        .toLowerCase()
        .split(/\s+/)
        .every((word) => text.includes(word));
}
