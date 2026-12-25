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
     * Folder yang boleh diketahui model. Model online tidak pernah melihat folder "Hanya model lokal".
     *
     * @param  Builder<Folder>  $query
     */
    public function scopeVisibleTo(Builder $query, bool $isLocal): void
    {
        $query->when(! $isLocal, fn (Builder $query) => $query->where('local_only', false));
    }
}
