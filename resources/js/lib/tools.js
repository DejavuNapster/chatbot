import { isRunning } from './command';

const STATES = {
    pending: (tool) => [`Pakai alat ${tool}`, 'belum dijalankan'],
    running: (tool) => [`Menjalankan ${tool}…`],
    finished: (tool) => [`${tool} selesai`],
    stopped: (tool) => [`${tool} dihentikan`],
    timed_out: (tool) => [`${tool} dihentikan`, 'melewati batas waktu'],
    interrupted: (tool) => [`${tool} terhenti`, 'aplikasinya mati saat alat berjalan'],
    failed: (tool) => [`${tool} gagal dijalankan`],
    declined: (tool) => [`${tool} tidak dijalankan`],
    cancelled: (tool) => [`${tool} tidak dijalankan`],
};

const ENDED = ['finished', 'stopped', 'timed_out', 'interrupted', 'failed'];

/**
 * @returns {{ title: string, detail: string, hasOutput: boolean, sharing: string }}
 */
export function describeToolUse(use) {
    const [title, detail = ''] = STATES[use.status](use.tool_name);
    const hasOutput = ENDED.includes(use.status);

    return {
        title: use.status === 'finished' && use.is_error ? `${use.tool_name} menjawab dengan kesalahan` : title,
        detail: [use.is_direct && 'langsung jalan', detail].filter(Boolean).join(', '),
        hasOutput,
        sharing: use.is_local ? '' : sharingOf(use.status, hasOutput),
    };
}

function sharingOf(status, hasOutput) {
    if (status === 'pending') {
        return 'Hasilnya akan dikirim ke model online ini.';
    }

    return hasOutput ? 'Hasil ini dikirim ke model.' : '';
}

/** Perintah atau alat yang sedang berjalan di percakapan ini, atau null. */
export function runningAction(messages) {
    return (
        messages
            .flatMap(({ commands = [], tool_uses: toolUses = [], browser_actions: browserActions = [], desktop_actions: desktopActions = [] }) => [
                ...commands.map(({ id, status }) => ({ url: `/commands/${id}`, status })),
                ...toolUses.map(({ id, status }) => ({ url: `/tool-uses/${id}`, status })),
                ...browserActions.map(({ id, status }) => ({ url: `/browser-actions/${id}`, status })),
                ...desktopActions.map(({ id, status }) => ({ url: `/desktop-actions/${id}`, status })),
            ])
            .find(isRunning) ?? null
    );
}

/** Perintah lengkapnya, untuk dibaca pengguna. Penulisannya sama dengan ToolServer::commandLine di server. */
export const commandLine = (command, args) => [command, ...args].map((part) => (part === '' || /[\s"]/u.test(part) ? `"${part.replaceAll('"', '\\"')}"` : part)).join(' ');

const fillRows = (rows) => (rows ?? []).map(({ name, value }) => ({ name, value: value ?? '' }));

/** Isi formulir server. Nilai yang tersimpan tidak pernah diterima dari server, jadi kolomnya kosong. */
export function toServerForm(server = {}) {
    return {
        name: server.name ?? '',
        transport: server.transport ?? 'program',
        command: server.command ?? '',
        args: (server.args ?? []).join('\n'),
        folder: server.folder ?? '',
        env: fillRows(server.env),
        url: server.url ?? '',
        headers: fillRows(server.headers),
        local_only: server.local_only ?? false,
    };
}

export function toServerInput(form) {
    const named = (rows) => rows.filter(({ name }) => name.trim() !== '');

    return {
        ...form,
        args: form.args
            .split('\n')
            .map((line) => line.trim())
            .filter(Boolean),
        env: named(form.env),
        headers: named(form.headers),
    };
}

/** Isian contoh dari JSON impor, misalnya ${GITHUB_TOKEN}, yang harus diganti pengguna. */
export const isTemplate = (value) => /\$\{[^}]+\}/.test(value ?? '');

/** Nilai yang ditulis petunjuk sebagai contoh dan harus diganti, misalnya <token> atau YOUR_API_KEY. */
export const isSample = (value) => isTemplate(value) || /<[^<>]+>|^your[-_ ]/i.test(value ?? '');

const comparable = (name) => name.trim().replace(/\s+/g, ' ').toLowerCase();

/** Skill yang akan diganti oleh skill impor bernama ini, atau null. */
export const sameSkill = (name, skills) => skills.find((skill) => comparable(skill.name) === comparable(name)) ?? null;
