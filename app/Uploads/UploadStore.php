<?php

namespace App\Uploads;

use App\Models\Upload;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class UploadStore
{
    public const EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'pdf', 'docx', 'xlsx', 'txt', 'md', 'csv'];

    private const IMAGE_MIMES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    public function __construct(private readonly DocumentTextExtractor $extractor) {}

    /**
     * @throws UnreadableDocument
     */
    public function store(UploadedFile $file): Upload
    {
        $extension = Str::lower($file->getClientOriginalExtension());
        $isImage = isset(self::IMAGE_MIMES[$extension]);

        $this->ensureContentMatches($file, $extension);

        $text = $isImage ? null : $this->extractor->extract($file->getRealPath(), $extension);

        $this->purgeUnsent();

        return Upload::query()->create([
            'original_name' => Str::limit($file->getClientOriginalName(), 200, ''),
            'path' => $file->storeAs('uploads', Str::uuid().'.'.$extension, ['disk' => Upload::DISK]),
            'mime' => (string) mime_content_type($file->getRealPath()),
            'size' => $file->getSize(),
            'kind' => $isImage ? Upload::IMAGE : Upload::DOCUMENT,
            'extracted_text' => $text?->text,
            'is_truncated' => $text->isTruncated ?? false,
        ]);
    }

    public function deleteForConversation(string $conversationId): void
    {
        $this->delete(Upload::query()->where('conversation_id', $conversationId));
    }

    /**
     * Hapus file yang diunggah tetapi tidak pernah dikirim.
     */
    public function purgeUnsent(): void
    {
        $this->delete(Upload::query()
            ->whereNull('conversation_id')
            ->where('created_at', '<', now()->subHours((int) config('chat.uploads.unsent_lifetime_hours'))));
    }

    /**
     * @param  Builder<Upload>  $query
     */
    private function delete(Builder $query): void
    {
        $uploads = $query->get(['id', 'path']);

        Storage::disk(Upload::DISK)->delete($uploads->pluck('path')->all());
        Upload::query()->whereKey($uploads->modelKeys())->delete();
    }

    /**
     * Periksa isi file, karena ekstensi bisa saja salah atau sengaja diganti.
     */
    private function ensureContentMatches(UploadedFile $file, string $extension): void
    {
        $head = (string) file_get_contents($file->getRealPath(), length: 8192);

        $matches = match (true) {
            isset(self::IMAGE_MIMES[$extension]) => mime_content_type($file->getRealPath()) === self::IMAGE_MIMES[$extension],
            $extension === 'pdf' => str_contains(substr($head, 0, 1024), '%PDF-'),
            in_array($extension, ['docx', 'xlsx'], true) => str_starts_with($head, "PK\x03\x04"),
            // Teks UTF-16 dari Excel atau Notepad punya byte nol, tetapi selalu diawali penanda BOM.
            default => ! str_contains($head, "\0") || str_starts_with($head, "\xFF\xFE") || str_starts_with($head, "\xFE\xFF"),
        };

        if (! $matches) {
            throw new UnreadableDocument("Isi file ini tidak cocok dengan jenisnya (.{$extension}).");
        }
    }
}
