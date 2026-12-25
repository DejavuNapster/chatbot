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

    public function __construct(private readonly DocumentTextExtractor $extractor) {}

    /**
     * @throws UnreadableDocument
     */
    public function store(UploadedFile $file): Upload
    {
        $extension = Str::lower($file->getClientOriginalExtension());
        $isImage = isset(FileContent::IMAGE_MIMES[$extension]);

        if (! FileContent::matches($file->getRealPath(), $extension)) {
            throw new UnreadableDocument("Isi file ini tidak cocok dengan jenisnya (.{$extension}).");
        }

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
     * @param  list<string>  $ids
     */
    public function deleteMany(array $ids): void
    {
        $this->delete(Upload::query()->whereKey($ids));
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
}
