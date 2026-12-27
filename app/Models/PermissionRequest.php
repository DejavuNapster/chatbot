<?php

namespace App\Models;

use App\Permissions\PermissionKind;
use App\Permissions\PermissionStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu permintaan izin dari model. Izinnya baru berubah setelah pengguna menekan tombolnya.
 *
 * @property int $id
 * @property string $conversation_id
 * @property ?string $message_id
 * @property string $tool_call_id
 * @property PermissionKind $kind
 * @property string $reason
 * @property ?int $folder_id folder yang diminta, atau yang dipilih pengguna
 * @property ?string $folder_name
 * @property list<string> $read bahan dari luar yang sudah dibaca model sebelum meminta
 * @property bool $is_local diminta oleh model lokal
 * @property PermissionStatus $status
 * @property ?Folder $folder
 */
class PermissionRequest extends Model
{
    protected $fillable = ['conversation_id', 'message_id', 'tool_call_id', 'kind', 'reason', 'folder_id', 'folder_name', 'read', 'is_local', 'status'];

    protected function casts(): array
    {
        return [
            'kind' => PermissionKind::class,
            'read' => 'array',
            'is_local' => 'boolean',
            'status' => PermissionStatus::class,
        ];
    }

    /**
     * @return BelongsTo<Folder, $this>
     */
    public function folder(): BelongsTo
    {
        return $this->belongsTo(Folder::class);
    }

    /**
     * Permintaannya seperti yang ditulis model.
     *
     * @return array<string, string>
     */
    public function arguments(): array
    {
        return [
            'izin' => $this->kind->value,
            'alasan' => $this->reason,
            ...$this->kind === PermissionKind::WriteFolder ? ['folder' => (string) $this->folder_name] : [],
        ];
    }

    /** Keputusan pengguna, sebagai jawaban atas panggilan alat dari model. */
    public function report(): string
    {
        return match ($this->status) {
            PermissionStatus::Granted => $this->grantedReport(),
            PermissionStatus::Declined => 'Pengguna menolak izin ini. Jangan memintanya lagi kecuali diminta. Kerjakan yang bisa dikerjakan tanpa izin itu, dan katakan apa adanya kalau ada yang tidak bisa.',
            default => 'Izin ini tidak jadi diberikan.',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'kind' => $this->kind->value,
            'reason' => $this->reason,
            'folder' => $this->folder_name === null ? null : ['name' => $this->folder_name, 'path' => $this->folder?->path],
            'read' => $this->read,
            'is_local' => $this->is_local,
            'status' => $this->status->value,
        ];
    }

    private function grantedReport(): string
    {
        $isHidden = $this->folder?->local_only === true && ! $this->is_local;

        return 'Pengguna mengizinkan. '.match (true) {
            $this->kind === PermissionKind::Commands => 'Lanjutkan dengan jalankan_perintah. Setiap perintah tetap disetujui pengguna satu per satu.',
            $this->kind === PermissionKind::PcStatus => 'Lanjutkan dengan kondisi_pc.',
            // Nama folder khusus model lokal tidak boleh sampai ke model online.
            $isHidden => 'Tetapi folder yang dipilihnya hanya untuk model lokal, jadi kamu tidak bisa membukanya. Katakan itu ke pengguna.',
            $this->folder === null => 'Tetapi foldernya sudah dicabut lagi, jadi tidak bisa dibuka.',
            default => "Folder \"{$this->folder->name}\" (".($this->folder->can_write ? 'boleh diubah' : 'hanya dibaca').') sekarang bisa kamu pakai lewat alat file.',
        };
    }
}
