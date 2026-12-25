const LOOPBACK = ['localhost', '127.0.0.1', '[::1]'];

/** Benar kalau alamat server menunjuk ke PC ini. */
export function isThisComputer(url) {
    return URL.canParse(url) && LOOPBACK.includes(new URL(url).hostname);
}
