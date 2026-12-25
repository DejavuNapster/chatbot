<?php

namespace App\Models;

use App\Files\LineDiff;
use App\Skills\DraftStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Skill baru atau perubahan skill yang disusun model. Tampil di bawah jawabannya sampai pengguna memutuskan.
 *
 * @property int $id
 * @property string $conversation_id
 * @property ?string $message_id
 * @property ?int $skill_id
 * @property string $name
 * @property string $when_to_use
 * @property string $steps
 * @property bool $local_only
 * @property ?array{name: string, when_to_use: string, steps: string, local_only: bool} $before
 * @property list<string> $read
 * @property DraftStatus $status
 * @property ?Skill $skill
 *
 * @phpstan-import-type Row from LineDiff
 */
class SkillDraft extends Model
{
    protected $fillable = ['conversation_id', 'message_id', 'skill_id', 'name', 'when_to_use', 'steps', 'local_only', 'before', 'read', 'status'];

    protected function casts(): array
    {
        return [
            'local_only' => 'boolean',
            'before' => 'array',
            'read' => 'array',
            'status' => DraftStatus::class,
        ];
    }

    /**
     * Skill yang diubah. Untuk skill baru, terisi setelah disimpan.
     *
     * @return BelongsTo<Skill, $this>
     */
    public function skill(): BelongsTo
    {
        return $this->belongsTo(Skill::class);
    }

    /** Skill-nya sudah berubah sejak draf ini disusun, jadi perbedaan yang dilihat pengguna tidak berlaku lagi. */
    public function isStale(): bool
    {
        return $this->before !== null && $this->skill !== null && $this->skill->content() !== $this->before;
    }

    /** Hasil panggilan alatnya untuk riwayat. */
    public function report(): string
    {
        return match ($this->status) {
            DraftStatus::Proposed => 'Drafnya tampil di bawah jawaban ini. Pengguna belum menyimpannya.',
            DraftStatus::Saved => 'Pengguna menyimpan skill ini.',
            DraftStatus::Discarded => 'Pengguna membuang draf ini, jadi tidak ada skill yang disimpan atau berubah.',
        };
    }

    /**
     * @return array{id: int, name: string, when_to_use: string, steps: string, local_only: bool, read: list<string>, status: string, changes: ?array{when_to_use: list<Row>, steps: list<Row>}}
     */
    public function summary(): array
    {
        return [
            ...$this->only(['id', 'name', 'when_to_use', 'steps', 'local_only', 'read']),
            'status' => $this->status->value,
            'changes' => $this->before === null ? null : ['when_to_use' => $this->changesIn('when_to_use'), 'steps' => $this->changesIn('steps')],
        ];
    }

    /**
     * Baris panjang tidak dipotong, karena yang tidak terlihat tetap akan dituruti model.
     *
     * @return list<Row> kosong kalau tidak ada yang berubah
     */
    private function changesIn(string $field): array
    {
        return $this->before[$field] === $this->{$field} ? [] : LineDiff::between($this->before[$field], $this->{$field}, PHP_INT_MAX);
    }
}
