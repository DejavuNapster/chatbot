import { afterEach, expect, it, vi } from 'vitest';
import { post } from './http';

afterEach(() => vi.unstubAllGlobals());

it('membawa pesan dan tautan bantuan dari aplikasi', async () => {
    vi.stubGlobal('fetch', async () => Response.json({ message: 'Kredit habis.', help_url: 'https://contoh.test/tagihan' }, { status: 422 }));

    await expect(post('/coba')).rejects.toMatchObject({ message: 'Kredit habis.', helpUrl: 'https://contoh.test/tagihan' });
});

it('membawa pesan untuk setiap isian yang salah', async () => {
    vi.stubGlobal('fetch', async () => Response.json({ message: 'Isi namanya.', errors: { name: ['Isi namanya.', 'Lain'], 'env.0.name': ['Salah.'] } }, { status: 422 }));

    await expect(post('/coba')).rejects.toMatchObject({ errors: { name: 'Isi namanya.', 'env.0.name': 'Salah.' } });
});

it('tidak membawa tautan kalau penyebabnya bukan dari penyedia', async () => {
    vi.stubGlobal('fetch', async () => Response.json({ message: 'rincian teknis', help_url: 'https://contoh.test' }, { status: 500 }));

    await expect(post('/coba')).rejects.toMatchObject({ message: 'Terjadi kesalahan di aplikasi. Rinciannya ada di log.', helpUrl: null });
});

it('menyebut jendela Chatbot saat aplikasinya mati', async () => {
    vi.stubGlobal('fetch', async () => {
        throw new TypeError('Failed to fetch');
    });

    await expect(post('/coba')).rejects.toThrow('Pastikan jendela Chatbot masih terbuka.');
});

it('meminta login lagi kalau sesinya sudah berakhir', async () => {
    vi.stubGlobal('fetch', async () => Response.json({ message: 'Unauthenticated.' }, { status: 401 }));

    await expect(post('/coba')).rejects.toThrow('Anda sudah keluar. Muat ulang halaman untuk login lagi.');
});
