<?php

namespace App\Models;

use App\Files\PlanStatus;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Satu rencana perubahan file dari model. Baru dijalankan setelah pengguna menyetujuinya.
 *
 * @property int $id
 * @property string $conversation_id
 * @property ?string $message_id
 * @property string $tool_call_id
 * @property string $tool
 * @property array<string, mixed> $arguments permintaan asli dari model
 * @property bool $is_local disusun oleh model lokal
 * @property bool $is_automatic dijalankan tanpa bertanya, karena percakapannya memakai mode Otomatis
 * @property PlanStatus $status
 * @property Collection<int, FilePlanItem> $items
 */
class FilePlan extends Model
{
    protected $fillable = ['conversation_id', 'message_id', 'tool_call_id', 'tool', 'arguments', 'is_local', 'is_automatic', 'status'];

    protected function casts(): array
    {
        return ['arguments' => 'array', 'is_local' => 'boolean', 'is_automatic' => 'boolean', 'status' => PlanStatus::class];
    }

    /**
     * @return HasMany<FilePlanItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(FilePlanItem::class)->orderBy('id');
    }

    /**
     * @return array{id: int, status: string, is_automatic: bool, items: list<array<string, mixed>>}
     */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status->value,
            'is_automatic' => $this->is_automatic,
            'items' => $this->items->map(fn (FilePlanItem $item): array => $item->summary())->all(),
        ];
    }
}
