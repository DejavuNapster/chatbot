<?php

namespace App\Models;

use App\Desktop\AppWindow;
use App\Desktop\DesktopKind;
use App\Pc\CommandStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Satu tindakan model di jendela aplikasi. Isi jendelanya tidak ikut disimpan.
 *
 * @property int $id
 * @property string $conversation_id
 * @property ?string $message_id
 * @property string $tool_call_id
 * @property DesktopKind $kind
 * @property array<string, mixed> $arguments
 * @property ?string $asks 'app' atau 'action', atau kosong kalau langsung dikerjakan
 * @property ?string $reason kenapa pengguna ditanya
 * @property string $app nama paket atau nama file programnya
 * @property string $app_name
 * @property ?string $launch nomor aplikasi di menu Start
 * @property ?int $handle nomor jendela, atau nol kalau sudah tertutup
 * @property ?string $window judul jendelanya
 * @property ?array{id: string, type: string, name: string, spot?: array{x: int, y: int, w: int, h: int}} $target elemen yang dipakai, dengan letaknya kalau hanya dikenali dari gambar
 * @property ?string $label nama tombol, kolom, atau pintasannya
 * @property list<array{name: string, value: string}> $fields yang sudah terisi di jendelanya
 * @property bool $is_local diajukan oleh model lokal
 * @property CommandStatus $status
 * @property ?string $note
 * @property ?Carbon $started_at
 * @property ?Carbon $finished_at
 */
class DesktopAction extends Model
{
    public const ASKS_APP = 'app';

    public const ASKS_ACTION = 'action';

    protected $fillable = [
        'conversation_id', 'message_id', 'tool_call_id', 'kind', 'arguments', 'asks', 'reason', 'app', 'app_name', 'launch', 'handle', 'window', 'target', 'label', 'fields',
        'is_local', 'status', 'note', 'started_at', 'finished_at',
    ];

    protected $attributes = ['fields' => '[]'];

    protected function casts(): array
    {
        return [
            'kind' => DesktopKind::class,
            'arguments' => 'array',
            'target' => 'array',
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
        return $this->kind === DesktopKind::Type && filter_var($this->arguments['enter'] ?? false, FILTER_VALIDATE_BOOL);
    }

    /** Elemennya hanya dikenali dari tangkapan jendela. */
    public function isOnPicture(): bool
    {
        return isset($this->target['spot']);
    }

    public function appWindow(): AppWindow
    {
        return new AppWindow($this->app, $this->app_name, $this->handle ?: null, $this->launch, (string) $this->window);
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            ...$this->only(['id', 'asks', 'reason', 'app_name', 'window', 'label', 'fields', 'is_local', 'note']),
            'kind' => $this->kind->value,
            'text' => $this->kind === DesktopKind::Type || $this->kind === DesktopKind::Choose ? $this->text() : '',
            'sends' => $this->sends(),
            'status' => $this->status->value,
            'has_picture' => $this->status === CommandStatus::Pending && $this->isOnPicture(),
        ];
    }
}
