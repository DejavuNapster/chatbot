<?php

namespace App\Chat;

use App\Memory\MemoryStore;
use App\Models\ConversationSummary;
use App\Skills\SkillStore;
use App\Uploads\UploadStore;
use Laravel\Ai\Models\Conversation;

/**
 * Menghapus percakapan beserta file dan usulannya. Ingatan dan skill dari sana tetap ada.
 */
class ConversationRemover
{
    public function __construct(
        private readonly ConversationActivity $activity,
        private readonly MemoryStore $memories,
        private readonly SkillStore $skills,
        private readonly UploadStore $uploads,
        private readonly Proposals $proposals,
    ) {}

    /**
     * @return bool salah kalau percakapannya masih bekerja, jadi tidak dihapus
     */
    public function remove(Conversation $conversation): bool
    {
        if ($this->activity->isBusy($conversation->id)) {
            return false;
        }

        $this->memories->releaseConversation($conversation->id);
        $this->skills->releaseConversation($conversation->id);
        $this->uploads->deleteForConversation($conversation->id);
        $this->proposals->deleteForConversation($conversation->id);
        ConversationSummary::query()->where('conversation_id', $conversation->id)->delete();
        $conversation->messages()->delete();
        $conversation->delete();

        return true;
    }
}
