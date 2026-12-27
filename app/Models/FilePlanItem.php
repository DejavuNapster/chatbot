<?php

namespace App\Models;

use App\Files\FileAction;
use App\Files\PlanItemStatus;
use Illuminate\Database\Eloquent\Model;

/**
 * Satu langkah di dalam rencana, untuk satu file atau folder.
 *
 * @property int $id
 * @property FileAction $action
 * @property ?string $source jalur seperti yang dilihat model, misalnya Unduhan/a.pdf
 * @property ?string $target
 * @property ?int $size
 * @property ?int $modified_at
 * @property ?int $file_count jumlah file di dalamnya, khusus menghapus folder
 * @property ?string $content isi baru, khusus menulis
 * @property ?list<array{type: string, text: string}> $diff
 * @property PlanItemStatus $status
 * @property ?string $note
 * @property ?array<string, mixed> $undo
 */
class FilePlanItem extends Model
{
    /** Catatan untuk file yang centangnya dilepas pengguna. */
    public const NOT_CHOSEN = 'tidak dipilih';

    public $timestamps = false;

    protected $fillable = ['action', 'source', 'target', 'size', 'modified_at', 'file_count', 'content', 'diff', 'status', 'note', 'undo'];

    protected function casts(): array
    {
        return [
            'action' => FileAction::class,
            'size' => 'integer',
            'modified_at' => 'integer',
            'file_count' => 'integer',
            'diff' => 'array',
            'status' => PlanItemStatus::class,
            'undo' => 'array',
        ];
    }

    /**
     * Alamat asli di PC tidak ikut dikirim ke halaman.
     *
     * @return array{id: int, action: string, source: ?string, target: ?string, size: ?int, file_count: ?int, diff: ?list<array{type: string, text: string}>, is_new: bool, status: string, can_undo: bool, note: ?string}
     */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action->value,
            'source' => $this->source,
            'target' => $this->target,
            'size' => $this->size,
            'file_count' => $this->file_count,
            'diff' => $this->diff,
            'is_new' => $this->action === FileAction::Write && $this->modified_at === null,
            'status' => $this->status->value,
            'can_undo' => $this->undo !== null,
            'note' => $this->note,
        ];
    }
}
