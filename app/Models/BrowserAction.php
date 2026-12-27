<?php

namespace App\Models;

use App\Browser\ActionKind;
use App\Pc\CommandStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Satu tindakan model di browser. Isi halamannya tidak ikut disimpan.
 *
 * @property int $id
 * @property string $conversation_id
 * @property ?string $message_id
 * @property string $tool_call_id
 * @property ActionKind $kind
 * @property array<string, mixed> $arguments
 * @property ?string $asks 'site' atau 'action', atau kosong kalau langsung dikerjakan
 * @property ?string $reason kenapa pengguna ditanya
 * @property ?string $site
 * @property ?string $url halaman tempat tindakannya, atau yang akan dibuka
 * @property ?string $label nama tombol atau kolomnya
 * @property ?string $target tujuan tautan atau formulirnya
 * @property list<array{name: string, value: string}> $fields isi formulir yang akan dikirim
 * @property bool $is_local diajukan oleh model lokal
 * @property CommandStatus $status
 * @property ?string $note
 * @property ?Carbon $started_at
 * @property ?Carbon $finished_at
 */
class BrowserAction extends Model
{
    public const ASKS_SITE = 'site';

    public const ASKS_ACTION = 'action';

    protected $fillable = [
        'conversation_id', 'message_id', 'tool_call_id', 'kind', 'arguments', 'asks', 'reason', 'site', 'url', 'label', 'target', 'fields',
        'is_local', 'status', 'note', 'started_at', 'finished_at',
    ];

    protected $attributes = ['fields' => '[]'];

    protected function casts(): array
    {
        return [
            'kind' => ActionKind::class,
            'arguments' => 'array',
            'fields' => 'array',
            'is_local' => 'boolean',
            'status' => CommandStatus::class,
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }

    public function number(): int
    {
        return (int) ($this->arguments['nomor'] ?? 0);
    }

    public function text(): string
    {
        return is_scalar($this->arguments['teks'] ?? null) ? (string) $this->arguments['teks'] : '';
    }

    /** Menekan Enter sesudah mengetik. */
    public function sends(): bool
    {
        return $this->kind === ActionKind::Type && filter_var($this->arguments['enter'] ?? false, FILTER_VALIDATE_BOOL);
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            ...$this->only(['id', 'asks', 'reason', 'site', 'url', 'label', 'target', 'fields', 'is_local', 'note']),
            'kind' => $this->kind->value,
            'text' => $this->kind->needsText() ? $this->text() : '',
            'sends' => $this->sends(),
            'status' => $this->status->value,
        ];
    }
}
