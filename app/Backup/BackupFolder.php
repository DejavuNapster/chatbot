<?php

namespace App\Backup;

use App\Models\Upload;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Tempat kerja cadangan di folder data aplikasi: hasil yang belum diunduh atau dipulihkan, dan data sebelum pemulihan terakhir.
 * Setiap folder berisi `data.sqlite` dan `uploads/`, seperti isi cadangannya.
 */
class BackupFolder
{
    public const DATABASE = 'data.sqlite';

    private const LEFT_AFTER_HOURS = 1;

    /**
     * @return string nomor folder baru yang kosong
     */
    public function create(): string
    {
        $id = (string) Str::uuid();
        File::ensureDirectoryExists($this->path($id).'/uploads');

        return $id;
    }

    public function path(string $id): string
    {
        return $this->root("work/{$id}");
    }

    /** Kosong kalau nomornya bukan buatan aplikasi ini, atau foldernya sudah dibersihkan. */
    public function find(string $id): ?string
    {
        return Str::isUuid($id) && is_dir($this->path($id)) ? $this->path($id) : null;
    }

    public function delete(string $id): void
    {
        File::deleteDirectory($this->path($id));
    }

    /** Buang yang ditinggalkan pengguna di tengah jalan, karena isinya percakapan. */
    public function cleanUp(): void
    {
        $oldest = now()->subHours(self::LEFT_AFTER_HOURS)->getTimestamp();
        $folders = is_dir($this->root('work')) ? File::directories($this->root('work')) : [];

        foreach (array_filter($folders, fn (string $folder): bool => filemtime($folder) < $oldest) as $folder) {
            File::deleteDirectory($folder);
        }
    }

    /**
     * Data sebelum pemulihan terakhir.
     */
    public function previous(): ?string
    {
        return is_file($this->root('previous').'/'.self::DATABASE) ? $this->root('previous') : null;
    }

    public function sizeOf(string $folder): int
    {
        return (int) array_sum(array_map(fn ($file): int => $file->getSize(), File::allFiles($folder)));
    }

    public function forgetPrevious(): void
    {
        File::deleteDirectory($this->root('previous'));
    }

    /**
     * Jadikan isi folder kerja ini data sebelumnya. Yang lama hanya disisihkan, supaya bisa ditaruh kembali.
     *
     * @return ?string nomor folder tempat yang lama disisihkan
     *
     * @throws BackupProblem
     */
    public function keepAsPrevious(string $id): ?string
    {
        $older = is_dir($this->root('previous')) ? (string) Str::uuid() : null;

        if ($older !== null && ! @rename($this->root('previous'), $this->path($older))) {
            throw BackupProblem::notSaved();
        }

        if (! @rename($this->path($id), $this->root('previous'))) {
            $this->putBack($older);

            throw BackupProblem::notSaved();
        }

        return $older;
    }

    /** Batalkan keepAsPrevious. */
    public function putBack(?string $older): void
    {
        $this->forgetPrevious();

        if ($older !== null) {
            @rename($this->path($older), $this->root('previous'));
        }
    }

    /**
     * Salin data yang sekarang.
     */
    public function fillWithCurrent(string $id): void
    {
        DB::statement('VACUUM INTO ?', [$this->path($id).'/'.self::DATABASE]);

        foreach (Upload::query()->pluck('path') as $path) {
            $this->link(Storage::disk(Upload::DISK)->path($path), $this->path($id).'/'.$path);
        }
    }

    /**
     * File unggahan tidak pernah diubah isinya, jadi dua tempat bisa berbagi satu file tanpa menambah ruang.
     */
    public function link(string $from, string $to): void
    {
        if (is_file($from) && ! @link($from, $to) && ! @copy($from, $to)) {
            throw BackupProblem::notSaved();
        }
    }

    private function root(string $name): string
    {
        return Storage::disk(Upload::DISK)->path("backup/{$name}");
    }
}
