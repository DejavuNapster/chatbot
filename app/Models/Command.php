<?php

namespace App\Models;

use App\Pc\CommandRisk;
use App\Pc\CommandStatus;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Satu perintah PowerShell dari model. Baru dijalankan setelah pengguna menyetujuinya.
 *
 * @property int $id
 * @property string $conversation_id
 * @property ?string $message_id
 * @property string $tool_call_id
 * @property array<string, mixed> $arguments permintaan asli dari model
 * @property string $command yang tampil di kartu dan dijalankan
 * @property string $purpose
 * @property string $folder alamat Windows tempat perintah berjalan
 * @property Collection<int, CommandRisk> $risks
 * @property bool $is_local diajukan oleh model lokal
 * @property CommandStatus $status
 * @property ?bool $is_shared keputusan pengguna untuk mengirim hasilnya ke model online
 * @property ?string $output
 * @property ?int $exit_code
 * @property ?Carbon $started_at
 * @property ?Carbon $finished_at
 */
class Command extends Model
{
    protected $fillable = [
        'conversation_id', 'message_id', 'tool_call_id', 'arguments', 'command', 'purpose', 'folder', 'risks',
        'is_local', 'status', 'is_shared', 'output', 'exit_code', 'started_at', 'finished_at',
    ];

    protected function casts(): array
    {
        return [
            'arguments' => 'array',
            'risks' => AsEnumCollection::of(CommandRisk::class),
            'is_local' => 'boolean',
            'status' => CommandStatus::class,
            'is_shared' => 'boolean',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /** Hasil untuk model online menunggu pengguna memilih Kirim hasil atau Jangan kirim. */
    public function awaitsSharing(): bool
    {
        return $this->status->hasEnded() && ! $this->is_local && $this->is_shared === null;
    }

    public function isVisibleToModel(): bool
    {
        return $this->is_local || $this->is_shared === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            ...$this->only(['id', 'command', 'purpose', 'folder', 'is_local', 'is_shared', 'exit_code']),
            'status' => $this->status->value,
            'risks' => $this->risks->map(fn (CommandRisk $risk): string => $risk->label())->all(),
            'output' => (string) $this->output,
            'seconds' => $this->finished_at === null ? null : (int) round($this->started_at?->diffInSeconds($this->finished_at) ?? 0),
        ];
    }
}
