import { expect, test } from 'vitest';
import { findServers, findSkillLink, isSkillFile } from './install';

const GITHUB = { command: 'npx', args: ['-y', 'server-github'], env: { TOKEN: 'rahasia {1}' } };
const json = (value) => JSON.stringify(value, null, 2);

/** Server yang ditemukan, seperti yang diterima aplikasi. */
const servers = (text) => JSON.parse(findServers(text).json).mcpServers;

test.each([
    ['Claude dan Cursor', json({ mcpServers: { github: GITHUB } })],
    ['VS Code', json({ inputs: [], servers: { github: GITHUB } })],
    ['daftar saja', json({ github: GITHUB })],
    ['potongan tanpa kurung luar', `"mcpServers": ${json({ github: GITHUB })}`],
    ['satu server tanpa kurung luar', `"github": ${json(GITHUB)}`],
    ['koma berlebih dan komentar', '{\n  // salin ini\n  "mcpServers": {"github": {"command": "npx", "args": ["-y", "server-github",], "env": {"TOKEN": "rahasia {1}"}, },}\n}'],
])('mengenali server dari bentuk %s', (_, text) => {
    expect(servers(`Tolong pasang ini:\n\`\`\`json\n${text}\n\`\`\`\nlalu pakai.`)).toEqual({ github: GITHUB });
});

test('hanya JSON dan pagar kodenya yang dihapus dari pesan', () => {
    const text = json({ mcpServers: { github: GITHUB } });

    expect(findServers(`Tolong pasang ini:\n\`\`\`json\n${text}\n\`\`\`\nlalu pakai.`).rest).toBe('Tolong pasang ini:\n\nlalu pakai.');
    expect(findServers(`Pasang {x} ${text}`).rest).toBe('Pasang {x}');
    expect(findServers(text).rest).toBe('');
});

test('alamat web dikenali, dan server tanpa nama diberi nama sementara', () => {
    expect(servers(json({ mcpServers: { linear: { url: 'https://mcp.linear.app/mcp' } } }))).toHaveProperty('linear.url');
    expect(servers(json({ type: 'http', url: 'https://contoh.com/mcp' }))).toEqual({ 'Server baru': { type: 'http', url: 'https://contoh.com/mcp' } });
});

test('JSON server yang terpotong tetap dikenali', () => {
    expect(findServers('Pasang ini\n{"mcpServers": {"github": {"command": "npx", "env": {"TOKEN": "rahasia"}}')).toEqual({ json: null, rest: null });
    expect(findServers('"github": {"command": "npx", "args": ["-y"], "env": {"TOKEN": "raha')).toEqual({ json: null, rest: null });
});

test.each([
    ['', 'kosong'],
    ['Apa itu mcpServers?', 'pertanyaan biasa'],
    ['{"nama": "Budi", "umur": 3}', 'JSON lain'],
    ['{"beranda": {"url": "https://contoh.com"}}', 'daftar tautan'],
    ['{"openapi": "3.1.0", "servers": [{"url": "https://contoh.com"}]}', 'OpenAPI'],
    ['{"scripts": {"build": {"command": "vite build"}}}', 'pengaturan lain'],
    ['{"mcpServers": {}}', 'daftar kosong'],
    ['function a() { return "{"; }', 'kode program'],
])('%s tidak dianggap server', (text) => {
    expect(findServers(text)).toBeNull();
});

test('pesan panjang penuh kurung tetap cepat diperiksa', () => {
    const start = performance.now();

    expect(findServers(`"command": "args" ${'{'.repeat(100_000)}`)).not.toBe(undefined);
    expect(performance.now() - start).toBeLessThan(500);
});

test.each([
    ['Coba https://github.com/anthropics/skills.', 'https://github.com/anthropics/skills'],
    ['(https://github.com/anthropics/skills/tree/main/skills/pdf)', 'https://github.com/anthropics/skills/tree/main/skills/pdf'],
    ['https://github.com/a/b/blob/main/SKILL.md?plain=1 bagus', 'https://github.com/a/b/blob/main/SKILL.md'],
    ['https://raw.githubusercontent.com/a/b/main/x/SKILL.md', 'https://raw.githubusercontent.com/a/b/main/x/SKILL.md'],
    ['https://contoh.com/a/b lalu https://github.com/a/b', 'https://github.com/a/b'],
])('menemukan tautan skill di %s', (text, link) => {
    expect(findSkillLink(text)).toBe(link);
});

test.each(['Halo', 'http://github.com/a/b', 'https://github.com/a', 'https://github.com/a/b/issues/3', 'https://github.com/a/b/blob/main/README.md', 'https://github.com.contoh.com/a/b'])(
    '%s bukan tautan skill',
    (text) => {
        expect(findSkillLink(text)).toBeNull();
    },
);

test('berkas skill dibedakan dari lampiran biasa', () => {
    expect(['SKILL.md', 'skill.MD', 'pdf.skill', 'kumpulan.ZIP'].every(isSkillFile)).toBe(true);
    expect(['catatan.md', 'myskill.md', 'foto.png', 'zip.txt'].some(isSkillFile)).toBe(false);
});
