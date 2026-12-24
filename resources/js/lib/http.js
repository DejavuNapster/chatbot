/** Kesalahan yang pesannya boleh ditampilkan langsung kepada pengguna. */
export class RequestFailed extends Error {}

function xsrfToken() {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

export async function post(url, body, signal) {
    const isForm = body instanceof FormData;
    let response;

    try {
        response = await fetch(url, {
            method: 'POST',
            signal,
            headers: {
                Accept: 'application/json, text/event-stream',
                'X-XSRF-TOKEN': xsrfToken(),
                ...(isForm ? {} : { 'Content-Type': 'application/json' }),
            },
            body: isForm ? body : JSON.stringify(body ?? {}),
        });
    } catch (error) {
        if (signal?.aborted) {
            throw error;
        }

        throw new RequestFailed('Tidak bisa terhubung ke aplikasi. Pastikan Herd masih menyala.');
    }

    if (response.ok) {
        return response;
    }

    if (response.status === 419) {
        throw new RequestFailed('Sesi halaman ini sudah kedaluwarsa. Muat ulang halaman, lalu coba lagi.');
    }

    const problem = await response.json().catch(() => null);

    throw new RequestFailed(
        response.status === 422 && problem?.message ? problem.message : 'Terjadi kesalahan di aplikasi. Rinciannya ada di log.',
    );
}
