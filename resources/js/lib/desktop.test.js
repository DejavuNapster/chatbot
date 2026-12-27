import { describe, expect, it } from 'vitest';
import { describeAppRequest, describeAppStep } from './desktop';

const action = (change = {}) => ({ id: 1, kind: 'klik', asks: null, app_name: 'Kalkulator', label: 'Simpan', text: '', sends: false, is_local: true, status: 'finished', ...change });

describe('describeAppRequest', () => {
    it('menyebut aplikasi yang diminta dan ke mana isinya dikirim', () => {
        const local = describeAppRequest(action({ asks: 'app', kind: 'buka', status: 'pending' }));
        const online = describeAppRequest(action({ asks: 'app', kind: 'buka', status: 'pending', is_local: false }));

        expect(local.title).toBe('Izinkan AI memakai Kalkulator?');
        expect(local.effect).toContain('ditanyakan lagi');
        expect(online.effect).toContain('dikirim ke penyedia model online');
        expect(online.effect).toContain('tangkapan layar jendelanya juga dikirim');
        expect(local.effect).toContain('dibaca dari tangkapan layar');
        expect(describeAppRequest(action({ asks: 'app', kind: 'buka', status: 'running' }))).toMatchObject({ title: 'Membuka Kalkulator', state: 'sedang dikerjakan' });
        expect(describeAppRequest(action({ asks: 'app', kind: 'buka', status: 'declined' })).title).toBe('Izin memakai Kalkulator');
    });

    it('menyebut tombol atau pintasannya', () => {
        expect(describeAppRequest(action({ asks: 'action', status: 'pending' }))).toMatchObject({ title: 'Klik "Simpan"', state: 'menunggu Anda', button: 'Klik' });
        expect(describeAppRequest(action({ asks: 'action', kind: 'pintasan', label: 'Ctrl+S' }))).toMatchObject({ title: 'Tekan Ctrl+S', state: 'sudah dikerjakan', button: 'Tekan' });
        expect(describeAppRequest(action({ asks: 'action', label: '' })).title).toBe('Klik (tanpa nama)');
    });
});

describe('describeAppStep', () => {
    it('menulis satu baris untuk setiap langkah', () => {
        expect(describeAppStep(action({ kind: 'buka', asks: 'app' }))).toBe('Membuka Kalkulator · disetujui Anda');
        expect(describeAppStep(action({ kind: 'ketik', label: 'Nama', text: 'Budi', sends: true }))).toBe('Mengetik di "Nama": "Budi", lalu Enter');
        expect(describeAppStep(action({ kind: 'gulir', label: null, status: 'failed' }))).toBe('Menggulir jendela · tidak berhasil');
    });
});
