<?php

namespace App\Chat;

use App\Ai\Effort;
use App\Models\ProviderModel;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Support\Collection;
use Laravel\Ai\Files\File;
use Laravel\Ai\Models\ConversationMessage;

final readonly class PendingTurn
{
    /**
     * @param  Collection<int, Upload>  $uploads
     * @param  ?Effort  $effort  kosong kalau modelnya tidak menyediakan pilihan ini
     * @param  ?ConversationMessage  $resumes  jawaban yang dijeda dan sekarang dilanjutkan. Teks dan lampirannya kosong
     */
    public function __construct(
        public User $user,
        public string $conversationId,
        public string $text,
        public Collection $uploads,
        public ProviderModel $model,
        public ?ConversationMessage $resumes = null,
        public ?Effort $effort = null,
    ) {}

    /**
     * @return array<int, File>
     */
    public function attachments(): array
    {
        return $this->uploads->map(fn (Upload $upload): File => $upload->toAttachment())->values()->all();
    }
}
