<?php

namespace App\Models;

use Database\Factories\MemoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu fakta tentang pengguna yang dipakai di semua percakapan.
 *
 * @property int $id
 * @property string $text
 * @property bool $local_only
 * @property ?string $conversation_id
 */
class Memory extends Model
{
    /** @use HasFactory<MemoryFactory> */
    use HasFactory;

    protected $fillable = ['text', 'local_only', 'conversation_id'];

    protected function casts(): array
    {
        return ['local_only' => 'boolean'];
    }

    /**
     * Ingatan yang boleh dibaca model. Model online tidak pernah menerima ingatan "Hanya model lokal".
     *
     * @param  Builder<Memory>  $query
     */
    public function scopeVisibleTo(Builder $query, bool $isLocal): void
    {
        $query->when(! $isLocal, fn (Builder $query) => $query->where('local_only', false));
    }
}
