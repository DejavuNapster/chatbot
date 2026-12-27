import { describe, expect, it } from 'vitest';
import { describeRequest, describeStep, siteOf, splitActions } from './browser';

const action = (change = {}) => ({ id: 1, kind: 'klik', asks: null, site: 'toko.com', url: 'https://toko.com/ssd', label: 'Kirim pesanan', text: '', sends: false, is_local: true, status: 'finished', ...change });

describe('describeRequest', () => {
    it('menyebut situs yang diminta dan ke mana isinya dikirim', () => {
        const local = describeRequest(action({ asks: 'site', kind: 'buka', status: 'pending' }));
        const online = describeRequest(action({ asks: 'site', kind: 'buka', status: 'pending', is_local: false }));

        expect(local.title).toBe('Izinkan AI memakai toko.com?');
        expect(local.effect).toContain('ditanyakan lagi');
        expect(online.effect).toContain('dikirim ke penyedia model online');
        expect(describeRequest(action({ asks: 'site', kind: 'buka', status: 'stopped' }))).toMatchObject({ title: 'Membuka toko.com', state: 'dihentikan' });
        expect(describeRequest(action({ asks: 'site', kind: 'buka', status: 'declined' })).title).toBe('Izin memakai toko.com');
    });

    it('menyebut nama tombolnya', () => {
        expect(describeRequest(action({ asks: 'action', status: 'pending' }))).toMatchObject({ title: 'Klik "Kirim pesanan"', state: 'menunggu Anda', button: 'Klik' });
        expect(describeRequest(action({ asks: 'action', status: 'pending', label: '' })).title).toBe('Klik (tanpa nama)');
    });
});

describe('describeStep', () => {
    it('menulis satu baris untuk setiap langkah', () => {
        expect(describeStep(action({ kind: 'buka' }))).toBe('Membuka https://toko.com/ssd');
        expect(describeStep(action({ kind: 'ketik', label: 'Cari', text: 'ssd 1 tb', sends: true }))).toBe('Mengetik di "Cari": "ssd 1 tb", lalu Enter');
        expect(describeStep(action({ kind: 'gulir', status: 'failed' }))).toBe('Menggulir halaman · tidak berhasil');
        expect(describeStep(action({ asks: 'action' }))).toBe('Mengeklik "Kirim pesanan" · disetujui Anda');
    });
});

describe('splitActions', () => {
    it('memisahkan yang ditanyakan dari langkah biasa', () => {
        const [plain, waiting, approved] = [action(), action({ id: 2, asks: 'action', status: 'pending' }), action({ id: 3, asks: 'site' })];
        const { cards, steps } = splitActions([plain, waiting, approved]);

        expect(cards).toEqual([waiting]);
        expect(steps).toEqual([plain, approved]);
        expect(splitActions(undefined)).toEqual({ cards: [], steps: [] });
    });
});

describe('siteOf', () => {
    it('hanya mengenali alamat web', () => {
        expect(siteOf('https://www.toko.com/a')).toBe('toko.com');
        expect(siteOf('mailto:a@b.com')).toBe('');
        expect(siteOf(null)).toBe('');
    });
});
