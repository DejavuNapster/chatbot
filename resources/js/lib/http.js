/** Kesalahan yang pesannya boleh ditampilkan langsung kepada pengguna. */
export class RequestFailed extends Error {
    /**
     * @param {Record<string, string>} errors  pesan pertama untuk setiap isian yang salah
     */
    constructor(message, helpUrl = null, errors = {}) {
        super(message);
        this.helpUrl = helpUrl;
        this.errors = errors;
    }
}

function xsrfToken() {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export async function get(url) {
    return (await send(url, { headers: { Accept: 'application/json' } })).json();
}

export const post = (url, body, signal) => submit('POST', url, body, signal);
export const put = (url, body) => submit('PUT', url, body);

function submit(method, url, body, signal) {
    const isForm = body instanceof FormData;

    return send(url, {
        method,
        signal,
        headers: {
            Accept: 'application/json, text/event-stream',
            'X-XSRF-TOKEN': xsrfToken(),
            ...(isForm ? {} : { 'Content-Type': 'application/json' }),
        },
        body: isForm ? body : JSON.stringify(body ?? {}),
    });
}

async function send(url, options) {
    let response;

    try {
        response = await fetch(url, options);
    } catch (error) {
        if (options.signal?.aborted) {
            throw error;
        }

        throw new RequestFailed('Tidak bisa terhubung ke aplikasi. Pastikan jendela Chatbot masih terbuka.');
    }

    if (response.ok) {
        return response;
    }

    if (response.status === 401) {
        throw new RequestFailed('Anda sudah keluar. Muat ulang halaman untuk login lagi.');
    }

    if (response.status === 419) {
        throw new RequestFailed('Sesi halaman ini sudah kedaluwarsa. Muat ulang halaman, lalu coba lagi.');
    }

    const problem = await response.json().catch(() => null);

    if (response.status === 422 && problem?.message) {
        throw new RequestFailed(problem.message, problem.help_url ?? null, Object.fromEntries(Object.entries(problem.errors ?? {}).map(([field, [first]]) => [field, first])));
    }

    throw new RequestFailed('Terjadi kesalahan di aplikasi. Rinciannya ada di log.');
}
