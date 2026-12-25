<?php

namespace App\Models;

use Database\Factories\MemoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laravel\Ai\Models\Conversation;

/**
 * Satu fakta tentang pengguna yang dipakai di semua percakapan.
 *
 * @property int $id
 * @property string $text
 * @property bool $local_only
 * @property ?string $conversation_id
 * @property ?Conversation $conversation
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
     * Percakapan asal. Kosong kalau ditambahkan sendiri oleh pengguna.
     *
     * @return BelongsTo<Conversation, $this>
     */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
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
