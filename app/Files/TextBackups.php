<?php

namespace App\Files;

use App\Models\FilePlanItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Isi lama file teks, supaya perubahannya bisa diurungkan. Disimpan di folder data aplikasi.
 */
class TextBackups
{
    private const DISK = 'local';

    private const FOLDER = 'file-backups';

    public function put(FilePlanItem $item, string $bytes): bool
    {
        return Storage::disk(self::DISK)->put($this->path($item), $bytes);
    }

    public function get(FilePlanItem $item): ?string
    {
        return Storage::disk(self::DISK)->get($this->path($item));
    }

    /**
     * @param  Collection<int, FilePlanItem>  $items
     */
    public function delete(Collection $items): void
    {
        Storage::disk(self::DISK)->delete($items->map($this->path(...))->all());
    }

    public function purgeOld(): void
    {
        $disk = Storage::disk(self::DISK);
        $oldest = now()->subDays((int) config('chat.files.backup_days'))->getTimestamp();

        $disk->delete(array_filter($disk->files(self::FOLDER), fn (string $path): bool => $disk->lastModified($path) < $oldest));
    }

    private function path(FilePlanItem $item): string
    {
        return self::FOLDER."/{$item->id}.txt";
    }
}
