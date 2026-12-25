<?php

namespace App\Files;

use App\Models\FilePlan;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Responses\Data\ToolCall;

class PlanStore
{
    public function __construct(private readonly TextBackups $backups) {}

    /**
     * @param  list<array<string, mixed>>  $items
     */
    public function propose(TurnFiles $turn, ToolCall $call, array $items): FilePlan
    {
        return DB::transaction(function () use ($turn, $call, $items): FilePlan {
            $plan = FilePlan::query()->create([
                'conversation_id' => $turn->conversationId,
                'tool_call_id' => $call->id,
                'tool' => $call->name,
                'arguments' => $call->arguments,
                'is_local' => $turn->isLocal,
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

    /** Rencana yang belum diputuskan gugur, karena percakapannya sudah berjalan tanpa rencana itu. */
    public function cancelPending(string $conversationId): void
    {
        FilePlan::query()
            ->where('conversation_id', $conversationId)
            ->where('status', PlanStatus::Pending)
            ->update(['status' => PlanStatus::Cancelled]);
    }

    /** Semua rencananya sudah diputuskan, dan model menunggu hasilnya. Kalau semuanya ditolak, tidak ada yang perlu dilanjutkan. */
    public function canResume(ConversationMessage $answer): bool
    {
        return $answer->status === MessageStatus::Paused
            && $this->hasAny($answer, [PlanStatus::Applied, PlanStatus::Undone])
            && ! $this->hasAny($answer, [PlanStatus::Pending, PlanStatus::Running]);
    }

    /** Ada file yang sudah diubah oleh rencana di jawaban ini. */
    public function hasRun(ConversationMessage $answer): bool
    {
        return $this->hasAny($answer, [PlanStatus::Running, PlanStatus::Applied, PlanStatus::Undone]);
    }

    /** Jawabannya diganti, dan rencananya belum pernah dijalankan. */
    public function discard(string $messageId): void
    {
        FilePlan::query()->where('message_id', $messageId)->delete();
    }

    /** Percakapannya dihapus. Filenya tetap seperti sekarang, tetapi tidak bisa diurungkan lagi. */
    public function deleteForConversation(string $conversationId): void
    {
        $plans = FilePlan::query()->where('conversation_id', $conversationId)->with('items:id,file_plan_id')->get();

        $this->backups->delete($plans->flatMap->items);
        FilePlan::query()->whereKey($plans->modelKeys())->delete();
    }

    /** Ada rencana yang belum punya jawaban untuk menampilkannya. */
    public function hasUnattached(string $conversationId): bool
    {
        return $this->unattached($conversationId)->exists();
    }

    /** Tampilkan rencana dari giliran ini di bawah jawabannya. */
    public function attach(string $conversationId, string $messageId): void
    {
        $this->unattached($conversationId)->update(['message_id' => $messageId]);
    }

    /**
     * @param  list<PlanStatus>  $statuses
     */
    private function hasAny(ConversationMessage $answer, array $statuses): bool
    {
        return FilePlan::query()->where('message_id', $answer->id)->whereIn('status', $statuses)->exists();
    }

    /**
     * @return Builder<FilePlan>
     */
    private function unattached(string $conversationId): Builder
    {
        return FilePlan::query()->where('conversation_id', $conversationId)->whereNull('message_id');
    }
}
