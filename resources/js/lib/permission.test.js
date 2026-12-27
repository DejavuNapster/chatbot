import { expect, test } from 'vitest';
import { describePermission } from './permission';

const request = (values) => ({ kind: 'perintah', status: 'pending', is_local: true, folder: null, read: [], ...values });

test('akibat izin disebutkan sesuai model yang meminta', () => {
    expect(describePermission(request({}))).toMatchObject({ title: 'Izin menjalankan perintah PowerShell', button: 'Izinkan untuk model lokal' });
    expect(describePermission(request({ is_local: false }))).toMatchObject({ button: 'Izinkan untuk semua model' });
    expect(describePermission(request({ is_local: false })).effect).toContain('termasuk model online');
    expect(describePermission(request({ kind: 'kondisi_pc', is_local: false })).effect).toContain('terkirim ke penyedia');
});

test('izin folder menyebut foldernya', () => {
    expect(describePermission(request({ kind: 'folder' }))).toMatchObject({ title: 'Izin membuka folder', button: 'Pilih folder' });
    expect(describePermission(request({ kind: 'ubah_folder', folder: { name: 'Unduhan', path: 'D:\\Unduhan' } })).title).toBe('Izin mengubah isi folder Unduhan');
});

test.each([
    ['pending', 'menunggu Anda'],
    ['granted', 'diizinkan'],
    ['declined', 'ditolak'],
    ['cancelled', 'tidak jadi diberikan'],
])('keadaan %s dijelaskan', (status, state) => {
    expect(describePermission(request({ status })).state).toBe(state);
});
