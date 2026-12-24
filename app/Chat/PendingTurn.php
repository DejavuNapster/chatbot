<?php

namespace App\Chat;

use App\Models\ProviderModel;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Support\Collection;
use Laravel\Ai\Files\File;

final readonly class PendingTurn
{
    /**
     * @param  Collection<int, Upload>  $uploads
     */
    public function __construct(
        public User $user,
        public string $conversationId,
        public string $text,
        public Collection $uploads,
        public ProviderModel $model,
    ) {}

    /**
     * @return array<int, File>
     */
    public function attachments(): array
    {
        return $this->uploads->map(fn (Upload $upload): File => $upload->toAttachment())->values()->all();
    }
}
