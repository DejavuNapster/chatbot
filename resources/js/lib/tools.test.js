import { expect, test } from 'vitest';
import { commandLine, describeToolUse, isSample, isTemplate, runningAction, sameSkill, toServerForm, toServerInput } from './tools';

const use = (values) => ({ status: 'finished', tool_name: 'echo', is_local: true, is_direct: false, is_error: false, ...values });

test.each([
    [{ status: 'pending' }, 'Pakai alat echo', 'belum dijalankan', false],
    [{ status: 'running' }, 'Menjalankan echo…', '', false],
    [{}, 'echo selesai', '', true],
    [{ is_direct: true }, 'echo selesai', 'langsung jalan', true],
    [{ is_error: true }, 'echo menjawab dengan kesalahan', '', true],
    [{ status: 'timed_out' }, 'echo dihentikan', 'melewati batas waktu', true],
    [{ status: 'failed' }, 'echo gagal dijalankan', '', true],
    [{ status: 'declined' }, 'echo tidak dijalankan', '', false],
])('menjelaskan pemakaian alat %j', (values, title, detail, hasOutput) => {
    expect(describeToolUse(use(values))).toMatchObject({ title, detail, hasOutput });
});

test('menjelaskan apakah model online menerima hasilnya', () => {
    const sharing = (values) => describeToolUse(use({ is_local: false, ...values })).sharing;

    expect(sharing({ status: 'pending' })).toBe('Hasilnya akan dikirim ke model online ini.');
    expect(sharing({})).toBe('Hasil ini dikirim ke model.');
    expect(sharing({ status: 'declined' })).toBe('');
    expect(sharing({ is_local: true })).toBe('');
});

test('menemukan perintah atau alat yang sedang berjalan', () => {
    const messages = [{ role: 'user' }, { commands: [{ id: 1, status: 'finished' }], tool_uses: [{ id: 7, status: 'running' }] }];

    expect(runningAction(messages)).toEqual({ url: '/tool-uses/7', status: 'running' });
    expect(runningAction([{ commands: [{ id: 1, status: 'stopping' }] }])).toEqual({ url: '/commands/1', status: 'stopping' });
    expect(runningAction([{ role: 'user' }])).toBeNull();
});

test('isian formulir server diubah bolak-balik tanpa kehilangan nama yang tersimpan', () => {
    const server = { name: 'A', transport: 'program', command: 'npx', args: ['-y', 'a b'], folder: null, env: [{ name: 'T', value: null }], url: null, headers: [], local_only: true };
    const form = toServerForm(server);

    expect(form).toMatchObject({ args: '-y\na b', folder: '', env: [{ name: 'T', value: '' }], url: '', local_only: true });
    expect(toServerInput({ ...form, args: '-y\r\n\n a b \n', env: [...form.env, { name: ' ', value: '' }] })).toMatchObject({ args: ['-y', 'a b'], env: [{ name: 'T', value: '' }] });
    expect(toServerForm()).toMatchObject({ name: '', transport: 'program', env: [], local_only: false });
});

test('perintah lengkap ditulis sama seperti di server', () => {
    expect(commandLine('npx', ['-y', 'a b', 'kata "x"', ''])).toBe('npx -y "a b" "kata \\"x\\"" ""');
});

test('mengenali isian contoh dari JSON impor', () => {
    expect([isTemplate('${TOKEN}'), isTemplate('Bearer ${input:a}'), isTemplate('$TOKEN'), isTemplate(null)]).toEqual([true, true, false, false]);
});

test('mengenali nilai contoh dari petunjuk di situs', () => {
    expect(['${TOKEN}', '<token-anda>', 'Bearer <token>', 'YOUR_API_KEY', 'your-key'].every(isSample)).toBe(true);
    expect(['ghp_a1b2', 'Bearer abc', '', 'C:\\yourfiles', null].some(isSample)).toBe(false);
});

test('skill bernama sama ditemukan tanpa membedakan huruf besar dan spasi', () => {
    const skills = [{ id: 1, name: 'Ringkas Rapat' }];

    expect(sameSkill(' ringkas   RAPAT ', skills)?.id).toBe(1);
    expect(sameSkill('ringkas', skills)).toBeNull();
});
