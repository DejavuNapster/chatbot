<?php

namespace App\Models;

use Database\Factories\UploadFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Laravel\Ai\Files\Document;
use Laravel\Ai\Files\File;
use Laravel\Ai\Files\Image;

/**
 * @property string $id
 * @property ?string $conversation_id
 * @property string $original_name
 * @property string $path
 * @property string $mime
 * @property int $size
 * @property string $kind
 * @property ?string $extracted_text
 * @property bool $is_truncated
 */
class Upload extends Model
{
    /** @use HasFactory<UploadFactory> */
    use HasFactory, HasUuids;

    public const DISK = 'local';

    public const IMAGE = 'image';

    public const DOCUMENT = 'document';

    protected $guarded = [];

    protected $hidden = ['extracted_text', 'path'];

    protected function casts(): array
    {
        return ['is_truncated' => 'boolean', 'size' => 'integer'];
    }

    public function isImage(): bool
    {
        return $this->kind === self::IMAGE;
    }

    public function toAttachment(): File
    {
        $file = $this->isImage()
            ? Image::fromStorage($this->path, self::DISK)
            : Document::fromStorage($this->path, self::DISK);

        return $file->as($this->original_name);
    }

    /**
     * @return array{id: string, name: string, kind: string, is_truncated: bool, url: string}
     */
    public function summary(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->original_name,
            'kind' => $this->kind,
            'is_truncated' => $this->is_truncated,
            'url' => route('uploads.show', $this, absolute: false),
        ];
    }

    /**
     * Untuk lampiran yang filenya sudah dihapus pengguna.
     *
     * @return array{id: null, name: string, kind: string, is_truncated: bool, url: null}
     */
    public static function missingSummary(?string $name): array
    {
        return ['id' => null, 'name' => $name ?? 'File', 'kind' => 'missing', 'is_truncated' => false, 'url' => null];
    }
}
