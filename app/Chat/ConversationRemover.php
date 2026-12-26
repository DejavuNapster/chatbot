<?php

namespace App\Chat;

use App\Files\PlanRunner;
use App\Files\PlanStatus;
use App\Memory\MemoryStore;
use App\Models\Command;
use App\Models\ConversationSummary;
use App\Models\FilePlan;
use App\Pc\CommandRunner;
use App\Pc\CommandStatus;
use App\Skills\SkillStore;
use App\Uploads\UploadStore;
use Laravel\Ai\Models\Conversation;

/**
 * Menghapus percakapan beserta file dan usulannya. Ingatan dan skill dari sana tetap ada.
 */
class ConversationRemover
{
    public function __construct(
        private readonly TurnRegistry $turns,
        private readonly PlanRunner $planRunner,
        private readonly CommandRunner $commandRunner,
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
        if ($this->isBusy($conversation->id)) {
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

    private function isBusy(string $conversationId): bool
    {
        // Yang tertinggal karena aplikasi mati tidak boleh menghalangi selamanya.
        $this->planRunner->recover($conversationId);
        $this->commandRunner->recover($conversationId);

        return $this->turns->active($conversationId) !== null
            || FilePlan::query()->where('conversation_id', $conversationId)->where('status', PlanStatus::Running)->exists()
            || Command::query()->where('conversation_id', $conversationId)->whereIn('status', [CommandStatus::Running, CommandStatus::Stopping])->exists();
    }
}
