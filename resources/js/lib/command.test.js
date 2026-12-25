import { expect, test } from 'vitest';
import { describeCommand, isRunning, reveal } from './command';

const command = (values) => ({ status: 'finished', is_local: true, is_shared: null, awaits_sharing: false, exit_code: 0, ...values });

test('huruf yang tidak terlihat ditampilkan sebagai kode', () => {
    expect(reveal('Get-Date\n\t| Out-Null é 日本')).toEqual([{ text: 'Get-Date\n\t| Out-Null é 日本', isCode: false }]);
    expect(reveal('rm \u202Etxt.a\u200B\u00A0b')).toEqual([
        { text: 'rm ', isCode: false },
        { text: 'U+202E', isCode: true },
        { text: 'txt.a', isCode: false },
        { text: 'U+200B', isCode: true },
        { text: 'U+00A0', isCode: true },
        { text: 'b', isCode: false },
    ]);
});

test.each(['\u0000', '\u001B', '\r', '\u00AD', '\u034F', '\u061C', '\u2028', '\u2066', '\u3000', '\u3164', '\uFEFF', '\u{E0041}'])('huruf tersembunyi %j ikut ditandai', (character) => {
    expect(reveal(`a${character}b`)[1].isCode).toBe(true);
});

test('hanya perintah yang belum berakhir dianggap berjalan', () => {
    expect(['pending', 'running', 'stopping', 'finished', 'declined'].filter((status) => isRunning({ status }))).toEqual(['running', 'stopping']);
});

test.each([
    [{ status: 'pending', exit_code: null }, 'Perintah PowerShell', 'belum dijalankan'],
    [{ status: 'stopping', exit_code: null }, 'Menghentikan perintah…', ''],
    [{ exit_code: 0 }, 'Perintah selesai', ''],
    [{ exit_code: 3 }, 'Perintah selesai', 'kode keluar 3, mungkin ada yang gagal'],
    [{ status: 'timed_out', exit_code: null }, 'Perintah dihentikan', 'melewati batas waktu'],
    [{ status: 'cancelled', exit_code: null }, 'Perintah tidak dijalankan', ''],
])('menjelaskan keadaan %j', (values, title, detail) => {
    expect(describeCommand(command(values))).toMatchObject({ title, detail });
});

test('menjelaskan apakah model online menerima hasilnya', () => {
    const sharing = (values) => describeCommand(command({ is_local: false, ...values })).sharing;

    expect(sharing({ awaits_sharing: true })).toBe('Model belum menerima hasil ini. Periksa dulu isinya.');
    expect(sharing({ is_shared: true })).toBe('Hasil ini dikirim ke model.');
    expect(sharing({ is_shared: false })).toBe('Hasil ini tidak dikirim ke model.');
    expect(sharing({ status: 'pending' })).toBe('');
    expect(sharing({ is_local: true })).toBe('');
});
