<?php

namespace App\Models;

use Database\Factories\FolderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Folder di PC ini yang boleh dipakai model.
 *
 * @property int $id
 * @property string $name nama yang dipakai model, misalnya "Unduhan"
 * @property string $path alamat asli di PC
 * @property bool $can_write
 * @property bool $local_only
 */
class Folder extends Model
{
    /** @use HasFactory<FolderFactory> */
    use HasFactory;

    protected $fillable = ['name', 'path', 'can_write', 'local_only'];

    protected function casts(): array
    {
        return [
            'can_write' => 'boolean',
            'local_only' => 'boolean',
        ];
    }

    /**
     * Semua folder untuk halaman yang mengelolanya.
     *
     * @return list<array<string, mixed>>
     */
    public static function summaries(): array
    {
        return self::query()->orderBy('name')->get()->map(fn (self $folder): array => [
            ...$folder->only(['id', 'name', 'path', 'can_write', 'local_only']),
            'exists' => is_dir($folder->path),
        ])->all();
    }

    /**
     * Folder yang boleh diketahui model. Model online tidak pernah melihat folder "Hanya model lokal".
     *
     * @param  Builder<Folder>  $query
     */
    public function scopeVisibleTo(Builder $query, bool $isLocal): void
    {
        $query->when(! $isLocal, fn (Builder $query) => $query->where('local_only', false));
    }
}
