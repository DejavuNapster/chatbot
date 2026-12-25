<?php

namespace App\Models;

use App\Memory\MemoryAction;
use App\Memory\MemoryChangeStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu hal yang dilakukan atau diusulkan model terhadap ingatan. Tampil di bawah jawabannya.
 *
 * @property int $id
 * @property string $conversation_id
 * @property ?string $message_id
 * @property ?int $memory_id
 * @property MemoryAction $action
 * @property MemoryChangeStatus $status
 * @property ?string $text
 * @property ?string $before
 * @property ?Memory $memory
 */
class MemoryChange extends Model
{
    protected $fillable = ['conversation_id', 'message_id', 'memory_id', 'action', 'status', 'text', 'before'];

    protected function casts(): array
    {
        return [
            'action' => MemoryAction::class,
            'status' => MemoryChangeStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Memory, $this>
     */
    public function memory(): BelongsTo
    {
        return $this->belongsTo(Memory::class);
    }

    /**
     * Pembatalan hanya aman selama ingatannya masih berisi teks dari perubahan ini.
     */
    public function canUndo(): bool
    {
        return $this->status === MemoryChangeStatus::Applied
            && $this->action !== MemoryAction::Forget
            && $this->memory?->text === $this->text;
    }
}
