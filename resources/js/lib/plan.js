const UNITS = ['B', 'KB', 'MB', 'GB', 'TB'];

export function formatSize(bytes) {
    const unit = bytes > 0 ? Math.min(Math.floor(Math.log2(bytes) / 10), UNITS.length - 1) : 0;

    return `${(bytes / 1024 ** unit).toLocaleString('id-ID', { maximumFractionDigits: unit > 1 ? 1 : 0 })} ${UNITS[unit]}`;
}

const folderOf = (path) => path.split('/').slice(0, -1).join('/');
const nameOf = (path) => path.split('/').at(-1);

function titleOf({ action, source, target }) {
    switch (action) {
        case 'move':
            return folderOf(source) === folderOf(target) ? `Ganti nama di ${folderOf(source)}` : `Pindahkan ke ${folderOf(target)}`;
        case 'copy':
            return `Salin ke ${folderOf(target)}`;
        case 'delete':
            return 'Hapus ke Recycle Bin';
        case 'make_folder':
            return 'Buat folder';
        default:
            return 'Tulis file teks';
    }
}

/** @returns {{ label: string, detail: string }} */
function describe({ action, source, target, size, file_count: fileCount, is_new: isNew }) {
    if (action === 'move' || action === 'copy') {
        const isRenamed = nameOf(source) !== nameOf(target);
        const from = isRenamed && folderOf(source) === folderOf(target) ? nameOf(source) : source;

        return { label: isRenamed ? `${from} → ${nameOf(target)}` : from, detail: '' };
    }

    if (action === 'delete') {
        return { label: source, detail: fileCount === null ? formatSize(size) : `folder berisi ${fileCount} file, ${formatSize(size)}` };
    }

    return { label: target, detail: action === 'write' ? (isNew ? 'file baru' : 'mengubah isinya') : '' };
}

/**
 * Kelompokkan isi rencana menurut tujuannya. Penghapusan selalu di urutan pertama, supaya tidak terlewat.
 *
 * @returns {{ title: string, isDeletion: boolean, entries: { item: object, label: string, detail: string }[] }[]}
 */
export function groupItems(items) {
    const groups = new Map();

    for (const item of items) {
        const title = titleOf(item);

        if (!groups.has(title)) {
            groups.set(title, { title, isDeletion: item.action === 'delete', entries: [] });
        }

        groups.get(title).entries.push({ item, ...describe(item) });
    }

    return [...groups.values()].sort((a, b) => b.isDeletion - a.isDeletion);
}

export const PLAN_TITLES = {
    pending: 'Rencana perubahan file',
    running: 'Rencana sedang dijalankan…',
    applied: 'Rencana sudah dijalankan',
    declined: 'Rencana tidak dijalankan',
    cancelled: 'Rencana tidak dijalankan',
    undone: 'Rencana sudah diurungkan',
};

const OUTCOMES = {
    applied: { done: 'selesai', skipped: 'dilewati', failed: 'gagal', blocked: 'tidak bisa dijalankan' },
    undone: { undone: 'dikembalikan', done: 'tidak bisa dikembalikan' },
};

/**
 * Hasil rencana yang sudah dijalankan atau diurungkan.
 *
 * @returns {{ summary: string, problems: { id: number, text: string }[], canUndo: boolean }}
 */
export function outcomeOf({ status, items }) {
    const outcomes = OUTCOMES[status] ?? {};
    const isProblem = (item) => outcomes[item.status] !== undefined && item.status !== (status === 'undone' ? 'undone' : 'done');

    return {
        summary: Object.entries(outcomes)
            .map(([name, label]) => [items.filter((item) => item.status === name).length, label])
            .filter(([count]) => count > 0)
            .map(([count, label]) => `${count} ${label}`)
            .join(', '),
        problems: items
            .filter(isProblem)
            .map((item) => ({ id: item.id, text: `${item.source ?? item.target}: ${item.note ?? outcomes[item.status]}` })),
        canUndo: status === 'applied' && items.some((item) => item.status === 'done' && item.can_undo),
    };
}
