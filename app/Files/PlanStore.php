<?php

namespace App\Files;

use App\Chat\ProposalStore;
use App\Models\FilePlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Responses\Data\ToolCall;

class PlanStore implements ProposalStore
{
    private const RUN = [PlanStatus::Running, PlanStatus::Applied, PlanStatus::Undone];

    public function __construct(private readonly TextBackups $backups) {}

    /**
     * @param  list<array<string, mixed>>  $items
     */
    public function propose(TurnFiles $turn, ToolCall $call, array $items, bool $isAutomatic = false): FilePlan
    {
        return DB::transaction(function () use ($turn, $call, $items, $isAutomatic): FilePlan {
            $plan = FilePlan::query()->create([
                'conversation_id' => $turn->conversationId,
                'tool_call_id' => $call->id,
                'tool' => $call->name,
                'arguments' => $call->arguments,
                'is_local' => $turn->isLocal,
                'is_automatic' => $isAutomatic,
                'status' => PlanStatus::Pending,
            ]);
            $plan->items()->createMany($items);

            return $plan;
        });
    }

    public function decline(FilePlan $plan): void
    {
        FilePlan::query()->whereKey($plan->id)->where('status', PlanStatus::Pending)->update(['status' => PlanStatus::Declined]);
    }

    public function cancelPending(string $conversationId): void
    {
        FilePlan::query()
            ->where('conversation_id', $conversationId)
            ->where('status', PlanStatus::Pending)
            ->update(['status' => PlanStatus::Cancelled]);
    }

    public function isUndecided(string $messageId): bool
    {
        return $this->hasAny($messageId, [PlanStatus::Pending, PlanStatus::Running]);
    }

    public function hasRun(string $messageId): bool
    {
        return $this->hasAny($messageId, self::RUN);
    }

    public function discard(string $messageId): void
    {
        FilePlan::query()->where('message_id', $messageId)->whereNotIn('status', self::RUN)->delete();
    }

    /** Percakapannya dihapus. Filenya tetap seperti sekarang, tetapi tidak bisa diurungkan lagi. */
    public function deleteForConversation(string $conversationId): void
    {
        $plans = FilePlan::query()->where('conversation_id', $conversationId)->with('items:id,file_plan_id')->get();

        $this->backups->delete($plans->flatMap->items);
        FilePlan::query()->whereKey($plans->modelKeys())->delete();
    }

    public function hasUnattached(string $conversationId): bool
    {
        return $this->unattached($conversationId)->exists();
    }

    public function attach(string $conversationId, string $messageId): void
    {
        $this->unattached($conversationId)->update(['message_id' => $messageId]);
    }

    /**
     * @param  list<PlanStatus>  $statuses
     */
    private function hasAny(string $messageId, array $statuses): bool
    {
        return FilePlan::query()->where('message_id', $messageId)->whereIn('status', $statuses)->exists();
    }

    /**
     * @return Builder<FilePlan>
     */
    private function unattached(string $conversationId): Builder
    {
        return FilePlan::query()->where('conversation_id', $conversationId)->whereNull('message_id');
    }
}
