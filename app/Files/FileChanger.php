<?php

namespace App\Files;

use App\Models\FilePlanItem;

/**
 * Menjalankan dan mengembalikan satu langkah di disk. Keadaannya selalu diperiksa ulang sebelum disentuh.
 */
class FileChanger
{
    private const REFUSED = 'sedang dipakai program lain, atau Windows menolaknya';

    private const CHANGED = 'berubah sejak pratinjau';

    public function __construct(private readonly FolderBrowser $browser, private readonly TextBackups $backups) {}

    /**
     * @return array<string, mixed> yang dibutuhkan untuk mengembalikannya
     *
     * @throws ItemProblem
     */
    public function apply(FolderAccess $access, FilePlanItem $item): array
    {
        return match ($item->action) {
            FileAction::Move, FileAction::Copy => $this->transfer($access, $item),
            FileAction::MakeFolder => $this->makeFolder($access, $item),
            FileAction::Write => $this->write($access, $item),
            FileAction::Delete => throw ItemProblem::failed('penghapusan harus lewat Recycle Bin'),
        };
    }

    /**
     * Pastikan file atau folder ini masih boleh dan masih sama, sebelum dipindahkan ke Recycle Bin.
     *
     * @return array{path: string, size: int}
     *
     * @throws ItemProblem
     */
    public function prepareDelete(FolderAccess $access, FilePlanItem $item): array
    {
        $source = $this->open($access, $item->source, writes: true);

        if ($item->file_count === null) {
            $this->ensureUnchanged($source, $item);
        } elseif (! $source->isDirectory() || $access->holdsOthers($source->real)
            || $this->browser->measure($access, $source->real) !== ['file_count' => $item->file_count, 'size' => $item->size]) {
            throw ItemProblem::skipped('isinya '.self::CHANGED);
        }

        return ['path' => $source->real, 'size' => (int) $item->size];
    }

    /**
     * @return array{path: string, size: int}|null file buatan rencana ini yang harus dipindahkan ke Recycle Bin
     *
     * @throws ItemProblem
     */
    public function revert(RecycleBin $bin, FilePlanItem $item): ?array
    {
        clearstatcache();
        $undo = $item->undo ?? [];

        if ($item->action === FileAction::Delete) {
            $this->restore($bin, $undo);
        } elseif ($item->action === FileAction::Move) {
            $this->ensureStillOurs($undo);
            $this->ensureFree($undo['from'], $undo['to']);
            $this->makeFolders(dirname($undo['from']));

            if (! @rename($undo['to'], $undo['from'])) {
                throw ItemProblem::failed(self::REFUSED);
            }
        } elseif ($item->action === FileAction::Write && $undo['had_content']) {
            $this->ensureStillOurs($undo);
            $before = $this->backups->get($item) ?? throw ItemProblem::failed('isi lamanya sudah tidak disimpan');

            if (@file_put_contents($undo['to'], $before, LOCK_EX) === false) {
                throw ItemProblem::failed(self::REFUSED);
            }

            @touch($undo['to'], $item->modified_at);
        } elseif ($item->action !== FileAction::MakeFolder && file_exists($undo['to'])) {
            $this->ensureStillOurs($undo);

            return ['path' => $undo['to'], 'size' => (int) $undo['size']];
        }

        return null;
    }

    /**
     * Hapus folder yang dibuat rencana, selama sudah kosong. Yang paling dalam lebih dulu.
     *
     * @param  list<string>  $folders
     */
    public function removeFolders(array $folders): void
    {
        usort($folders, fn (string $a, string $b): int => strlen($b) <=> strlen($a));
        array_map(fn (string $folder): bool => @rmdir($folder), $folders);
        clearstatcache();
    }

    /**
     * @return array<string, mixed>
     */
    private function transfer(FolderAccess $access, FilePlanItem $item): array
    {
        $source = $this->open($access, $item->source, writes: $item->action === FileAction::Move);
        $target = $this->open($access, $item->target, writes: true);
        $isRename = WindowsPath::same($source->real, $target->real);

        if ($item->size !== null) {
            $this->ensureUnchanged($source, $item);
        } elseif (! $source->isDirectory() || $access->holdsOthers($source->real) || $this->browser->measure($access, $source->real) === null) {
            throw ItemProblem::skipped(self::CHANGED);
        }

        if ($isRename) {
            $target = $target->named(basename($item->target));
        } elseif ($target->exists()) {
            throw ItemProblem::skipped('sudah ada file bernama sama di tujuan');
        }

        $folders = $this->makeFolders(dirname($target->real));
        $isDone = $item->action === FileAction::Move
            ? @rename($source->real, $target->real)
            // Tanggal aslinya dipertahankan, seperti kalau disalin lewat File Explorer.
            : @copy($source->real, $target->real) && @touch($target->real, $item->modified_at);

        if (! $isDone) {
            $this->removeFolders($folders);

            throw ItemProblem::failed(self::REFUSED);
        }

        return ['from' => $source->real, 'to' => $target->real, 'folders' => $folders, ...$this->fingerprint($target->real)];
    }

    /**
     * @return array<string, mixed>
     */
    private function makeFolder(FolderAccess $access, FilePlanItem $item): array
    {
        $target = $this->open($access, $item->target, writes: true);

        if ($target->exists()) {
            throw ItemProblem::skipped('sudah ada');
        }

        return ['to' => $target->real, 'folders' => $this->makeFolders($target->real)];
    }

    /**
     * @return array<string, mixed>
     */
    private function write(FolderAccess $access, FilePlanItem $item): array
    {
        $target = $this->open($access, $item->target, writes: true);
        $hadContent = $item->size !== null;

        if ($hadContent) {
            $this->ensureUnchanged($target, $item);
        } elseif ($target->exists()) {
            throw ItemProblem::skipped('sudah ada file bernama sama');
        }

        $before = $hadContent ? (string) file_get_contents($target->real) : '';

        if ($hadContent && ! $this->backups->put($item, $before)) {
            throw ItemProblem::failed('isi lamanya tidak bisa disimpan untuk Urungkan');
        }

        $folders = $this->makeFolders(dirname($target->real));

        if (@file_put_contents($target->real, TextFile::parse($before)->encode((string) $item->content), LOCK_EX) === false) {
            throw ItemProblem::failed(self::REFUSED);
        }

        return ['to' => $target->real, 'folders' => $folders, 'had_content' => $hadContent, ...$this->fingerprint($target->real)];
    }

    /**
     * @param  array<string, mixed>  $undo
     */
    private function restore(RecycleBin $bin, array $undo): void
    {
        if (($undo['bin'] ?? null) === null) {
            throw ItemProblem::failed('ada di Recycle Bin, dan harus dikembalikan dari sana');
        }

        if (! file_exists($undo['bin'])) {
            throw ItemProblem::failed('sudah tidak ada di Recycle Bin');
        }

        $this->ensureFree($undo['from']);
        $this->makeFolders(dirname($undo['from']));

        if (! $bin->restore($undo['bin'], $undo['from'])) {
            throw ItemProblem::failed(self::REFUSED);
        }
    }

    private function open(FolderAccess $access, string $path, bool $writes): FilePath
    {
        try {
            $file = $access->resolve($path);
        } catch (PathNotAllowed) {
            throw ItemProblem::skipped('foldernya tidak bisa diakses lagi');
        }

        if ($writes && ! $file->folder->can_write) {
            throw ItemProblem::skipped('foldernya sekarang hanya boleh dibaca');
        }

        return $file;
    }

    private function ensureUnchanged(FilePath $file, FilePlanItem $item): void
    {
        if (! $file->isFile()) {
            throw ItemProblem::skipped('sudah tidak ada');
        }

        if ($this->fingerprint($file->real) !== ['size' => $item->size, 'modified_at' => $item->modified_at]) {
            throw ItemProblem::skipped(self::CHANGED);
        }
    }

    /**
     * @param  array<string, mixed>  $undo
     */
    private function ensureStillOurs(array $undo): void
    {
        if (! file_exists($undo['to'])) {
            throw ItemProblem::failed('sudah dipindahkan atau dihapus');
        }

        if ($this->fingerprint($undo['to']) !== ['size' => $undo['size'], 'modified_at' => $undo['modified_at']]) {
            throw ItemProblem::failed('sudah diubah setelah rencana dijalankan');
        }
    }

    private function ensureFree(string $path, ?string $exceptRenaming = null): void
    {
        if (file_exists($path) && ($exceptRenaming === null || ! WindowsPath::same($path, $exceptRenaming))) {
            throw ItemProblem::failed('sudah ada file lain di tempat asalnya');
        }
    }

    /**
     * Folder tidak punya ukuran, dan isinya boleh berubah.
     *
     * @return array{size: ?int, modified_at: ?int}
     */
    private function fingerprint(string $real): array
    {
        clearstatcache(true, $real);

        return is_file($real)
            ? ['size' => (int) filesize($real), 'modified_at' => (int) filemtime($real)]
            : ['size' => null, 'modified_at' => null];
    }

    /**
     * @return list<string> folder yang baru dibuat, dari yang paling luar
     *
     * @throws ItemProblem
     */
    private function makeFolders(string $real): array
    {
        $missing = [];

        for ($folder = $real; ! is_dir($folder) && dirname($folder) !== $folder; $folder = dirname($folder)) {
            array_unshift($missing, $folder);
        }

        if ($missing !== [] && ! @mkdir($real, recursive: true)) {
            throw ItemProblem::failed('folder tujuannya tidak bisa dibuat');
        }

        return $missing;
    }
}
