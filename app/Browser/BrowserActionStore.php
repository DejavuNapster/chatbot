<?php

namespace App\Browser;

use App\Chat\ProposalStore;
use App\Models\BrowserAction;
use App\Models\BrowserSite;
use App\Pc\CommandStatus;
use Illuminate\Database\Eloquent\Builder;

class BrowserActionStore implements ProposalStore
{
    private const NOT_RUN = [CommandStatus::Pending, CommandStatus::Declined, CommandStatus::Cancelled];

    public function decline(BrowserAction $action): void
    {
        BrowserAction::query()->whereKey($action->id)->where('status', CommandStatus::Pending)->update(['status' => CommandStatus::Declined]);
    }

    public function stop(BrowserAction $action): void
    {
        BrowserAction::query()->whereKey($action->id)->where('status', CommandStatus::Running)->update(['status' => CommandStatus::Stopped, 'finished_at' => now()]);
    }

    public function cancelPending(string $conversationId): void
    {
        BrowserAction::query()->where('conversation_id', $conversationId)->where('status', CommandStatus::Pending)->update(['status' => CommandStatus::Cancelled]);
    }

    public function isUndecided(string $messageId): bool
    {
        return BrowserAction::query()->where('message_id', $messageId)->whereIn('status', [CommandStatus::Pending, CommandStatus::Running])->exists();
    }

    public function hasRun(string $messageId): bool
    {
        return BrowserAction::query()->where('message_id', $messageId)->whereNotIn('status', self::NOT_RUN)->exists();
    }

    public function hasUnattached(string $conversationId): bool
    {
        return $this->unattached($conversationId)->exists();
    }

    public function attach(string $conversationId, string $messageId): void
    {
        $this->unattached($conversationId)->update(['message_id' => $messageId]);
    }

    public function discard(string $messageId): void
    {
        BrowserAction::query()->where('message_id', $messageId)->whereIn('status', self::NOT_RUN)->delete();
    }

    public function deleteForConversation(string $conversationId): void
    {
        BrowserAction::query()->where('conversation_id', $conversationId)->delete();
        BrowserSite::query()->where('conversation_id', $conversationId)->delete();
    }

    /**
     * @return Builder<BrowserAction>
     */
    private function unattached(string $conversationId): Builder
    {
        return BrowserAction::query()->where('conversation_id', $conversationId)->whereNull('message_id');
    }
}
