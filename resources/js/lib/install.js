/** Kurung kurawal yang tidak pernah ditutup membuat sisa pesannya diperiksa ulang, jadi jumlahnya dibatasi. */
const MAX_UNCLOSED = 20;

const BROKEN = { json: null, rest: null };

const isObject = (value) => typeof value === 'object' && value !== null && !Array.isArray(value);
const addressOf = ({ url, httpUrl, serverUrl }) => url ?? httpUrl ?? serverUrl;

/** Cukup untuk isi mcpServers, karena nama daftarnya sudah menjelaskan maksudnya. */
const isServer = (value) => isObject(value) && (typeof value.command === 'string' || typeof addressOf(value) === 'string');

/** Tanpa nama daftar, bentuknya harus lebih khas supaya JSON lain tetap terkirim seperti biasa. */
const isClearlyServer = (value) =>
    isServer(value) &&
    (typeof value.command === 'string' ? Array.isArray(value.args) || isObject(value.env) : isObject(value.headers) || ['http', 'sse', 'streamable-http'].includes(value.type));

/** Kunci yang membedakan JSON server yang rusak dari kurung kurawal biasa. */
const looksLikeServers = (text) => /"mcpServers"\s*:\s*\{\s*"/.test(text) || (/"command"\s*:/.test(text) && /"args"\s*:/.test(text));

function serversIn(data) {
    const listed = data.mcpServers ?? data.mcp?.servers ?? data.servers;

    if (isObject(listed)) {
        return Object.values(listed).some(isServer) ? listed : null;
    }

    const values = Object.values(data);

    return values.length > 0 && values.every(isClearlyServer) ? data : null;
}

/** Posisi sesudah kurung penutupnya, atau -1 kalau tidak pernah ditutup. */
function endOfObject(text, start) {
    let depth = 0;

    for (let index = start; index < text.length; index++) {
        if (text[index] === '"') {
            for (index++; index < text.length && text[index] !== '"'; index++) {
                if (text[index] === '\\') {
                    index++;
                }
            }
        } else if (text[index] === '{') {
            depth++;
        } else if (text[index] === '}' && --depth === 0) {
            return index + 1;
        }
    }

    return -1;
}

/** Petunjuk di situs sering memuat komentar dan koma berlebih, yang ditolak JSON. */
function parse(text) {
    const cleaned = text
        .replace(/"(?:\\.|[^"\\])*"|\/\/[^\n]*|\/\*[\s\S]*?\*\//g, (part) => (part[0] === '"' ? part : ''))
        .replace(/"(?:\\.|[^"\\])*"|,(?=\s*[}\]])/g, (part) => (part[0] === '"' ? part : ''));

    try {
        return JSON.parse(cleaned);
    } catch {
        return null;
    }
}

/** Pesan tanpa JSON itu dan pagar kode di sekelilingnya. */
const without = (text, start, end) => (text.slice(0, start).replace(/```\w*\s*$/, '') + text.slice(end).replace(/^\s*```/, '')).trim();

/**
 * Cari JSON server MCP di dalam pesan. JSON-nya disusun ulang dalam bentuk yang diterima server.
 *
 * @returns {{ json: ?string, rest: ?string }|null} isinya null kalau JSON-nya rusak atau terpotong
 */
export function findServers(text) {
    if (!/"(?:command|url|httpUrl|serverUrl|mcpServers)"\s*:/.test(text)) {
        return null;
    }

    let isBroken = false;
    let unclosed = 0;

    for (let start = text.indexOf('{'); start !== -1 && unclosed < MAX_UNCLOSED; ) {
        const end = endOfObject(text, start);

        if (end === -1) {
            // Isinya tidak ditebak, karena bagian yang hilang bisa mengubah artinya.
            if (looksLikeServers(text.slice(start))) {
                return BROKEN;
            }

            unclosed++;
            start = text.indexOf('{', start + 1);

            continue;
        }

        const data = parse(text.slice(start, end));
        // Sebagian petunjuk hanya menampilkan "nama": {…} tanpa kurung terluarnya.
        const [label, name] = text.slice(0, start).match(/"([^"\n]+)"\s*:\s*$/) ?? ['', 'Server baru'];
        const servers = data === null ? null : serversIn(isServer(data) || ['mcpServers', 'servers'].includes(name) ? { [name]: data } : data);

        if (servers !== null) {
            return { json: JSON.stringify({ mcpServers: servers }), rest: without(text, start - label.length, end) };
        }

        isBroken ||= data === null && looksLikeServers(text.slice(start, end));
        start = text.indexOf('{', end);
    }

    return isBroken ? BROKEN : null;
}

const SKILL_LINKS = [/^https:\/\/(?:www\.)?github\.com\/[\w.-]+\/[\w.-]+(?:\/tree\/.+|\/blob\/.+\/SKILL\.md)?\/?$/i, /^https:\/\/raw\.githubusercontent\.com\/.+\/SKILL\.md$/i];

/** Tautan GitHub pertama yang mungkin berisi skill. Isinya baru diketahui setelah diambil. */
export function findSkillLink(text) {
    return (
        (text.match(/https:\/\/[^\s<>"'()[\]]+/g) ?? [])
            .map((link) => link.replace(/[?#].*$/, '').replace(/[.,;:!]+$/, ''))
            .find((link) => SKILL_LINKS.some((pattern) => pattern.test(link))) ?? null
    );
}

/** Berkas yang dipasang sebagai skill, bukan dilampirkan ke pesan. */
export const isSkillFile = (name) => /^skill\.md$|\.(?:skill|zip)$/i.test(name);
