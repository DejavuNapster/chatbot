<?php

namespace App\Models;

use App\Pc\CommandStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Satu pemakaian alat dari server yang dipasang pengguna.
 *
 * @property int $id
 * @property string $conversation_id
 * @property ?string $message_id
 * @property string $tool_call_id
 * @property ?int $server_tool_id kosong kalau alatnya sudah tidak ada
 * @property string $alias
 * @property string $server_name nama saat dipakai
 * @property string $tool_name nama saat dipakai
 * @property array<string, mixed> $arguments
 * @property bool $is_local diajukan oleh model lokal
 * @property bool $is_direct berjalan tanpa menunggu persetujuan
 * @property CommandStatus $status
 * @property bool $is_error alatnya menjawab dengan kesalahan
 * @property ?string $output
 * @property ?Carbon $started_at
 * @property ?Carbon $finished_at
 * @property ?ServerTool $tool
 */
class ToolUse extends Model
{
    protected $fillable = [
        'conversation_id', 'message_id', 'tool_call_id', 'server_tool_id', 'alias', 'server_name', 'tool_name', 'arguments',
        'is_local', 'is_direct', 'status', 'is_error', 'output', 'started_at', 'finished_at',
    ];

    protected $attributes = ['is_error' => false];

    protected function casts(): array
    {
        return [
            'arguments' => 'array',
            'is_local' => 'boolean',
            'is_direct' => 'boolean',
            'is_error' => 'boolean',
            'status' => CommandStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ServerTool, $this>
     */
    public function tool(): BelongsTo
    {
        return $this->belongsTo(ServerTool::class, 'server_tool_id');
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $text = fn (mixed $value): string => is_string($value) ? $value : (string) json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return [
            ...$this->only(['id', 'server_name', 'tool_name', 'is_local', 'is_direct', 'is_error']),
            'status' => $this->status->value,
            'arguments' => array_map(fn (int|string $name, mixed $value): array => ['name' => (string) $name, 'text' => $text($value)], array_keys($this->arguments), $this->arguments),
            'hints' => $this->tool?->hints() ?? [],
            'output' => (string) $this->output,
            'seconds' => $this->finished_at === null ? null : (int) round($this->started_at?->diffInSeconds($this->finished_at) ?? 0),
        ];
    }
}
