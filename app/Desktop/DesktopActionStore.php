<?php

namespace App\Desktop;

use App\Chat\ProposalStore;
use App\Models\DesktopAction;
use App\Models\DesktopApp;
use App\Pc\CommandStatus;
use Illuminate\Database\Eloquent\Builder;

class DesktopActionStore implements ProposalStore
{
    private const NOT_RUN = [CommandStatus::Pending, CommandStatus::Declined, CommandStatus::Cancelled];

    public function __construct(private readonly ElementNumbers $numbers, private readonly PictureStore $pictures) {}

    public function decline(DesktopAction $action): void
    {
        DesktopAction::query()->whereKey($action->id)->where('status', CommandStatus::Pending)->update(['status' => CommandStatus::Declined]);
        $this->pictures->forget($action->id);
    }

    public function stop(DesktopAction $action): void
    {
        DesktopAction::query()->whereKey($action->id)->where('status', CommandStatus::Running)->update(['status' => CommandStatus::Stopped, 'finished_at' => now()]);
    }

    public function cancelPending(string $conversationId): void
    {
        $pending = DesktopAction::query()->where('conversation_id', $conversationId)->where('status', CommandStatus::Pending);
        $pending->pluck('id')->each(fn (int $id) => $this->pictures->forget($id));
        $pending->update(['status' => CommandStatus::Cancelled]);
    }

    public function isUndecided(string $messageId): bool
    {
        return DesktopAction::query()->where('message_id', $messageId)->whereIn('status', [CommandStatus::Pending, CommandStatus::Running])->exists();
    }

    public function hasRun(string $messageId): bool
    {
        return DesktopAction::query()->where('message_id', $messageId)->whereNotIn('status', self::NOT_RUN)->exists();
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
        DesktopAction::query()->where('message_id', $messageId)->whereIn('status', self::NOT_RUN)->delete();
    }

    public function deleteForConversation(string $conversationId): void
    {
        $actions = DesktopAction::query()->where('conversation_id', $conversationId);
        $actions->pluck('id')->each(fn (int $id) => $this->pictures->forget($id));
        $actions->delete();
        DesktopApp::query()->where('conversation_id', $conversationId)->delete();
        $this->numbers->forget($conversationId);
    }

    /**
     * @return Builder<DesktopAction>
     */
    private function unattached(string $conversationId): Builder
    {
        return DesktopAction::query()->where('conversation_id', $conversationId)->whereNull('message_id');
    }
}
