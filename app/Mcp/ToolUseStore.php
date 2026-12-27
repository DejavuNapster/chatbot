<?php

namespace App\Mcp;

use App\Chat\ProposalStore;
use App\Models\ServerTool;
use App\Models\ToolUse;
use App\Pc\CommandStatus;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Responses\Data\ToolCall;

class ToolUseStore implements ProposalStore
{
    private const NOT_RUN = [CommandStatus::Pending, CommandStatus::Declined, CommandStatus::Cancelled];

    /**
     * @param  bool  $isDirect  langsung dijalankan pemanggilnya, tanpa menunggu pengguna
     */
    public function propose(TurnTools $turn, ToolCall $call, ServerTool $tool, bool $isDirect): ToolUse
    {
        return ToolUse::query()->create([
            'conversation_id' => $turn->files->conversationId,
            'tool_call_id' => $call->id,
            'server_tool_id' => $tool->id,
            'alias' => $tool->alias,
            'server_name' => $tool->server->name,
            'tool_name' => $tool->title ?? $tool->name,
            'arguments' => $call->arguments,
            'is_local' => $turn->files->isLocal,
            'is_direct' => $isDirect,
            'status' => $isDirect ? CommandStatus::Running : CommandStatus::Pending,
            'started_at' => $isDirect ? now() : null,
        ])->setRelation('tool', $tool);
    }

    public function decline(ToolUse $use): void
    {
        ToolUse::query()->whereKey($use->id)->where('status', CommandStatus::Pending)->update(['status' => CommandStatus::Declined]);
    }

    /** Langsung dianggap berhenti, karena server web tidak bisa dipaksa. Hasil yang datang sesudahnya diabaikan ToolUseRunner. */
    public function stop(ToolUse $use): void
    {
        ToolUse::query()->whereKey($use->id)->where('status', CommandStatus::Running)->update(['status' => CommandStatus::Stopped, 'finished_at' => now()]);
    }

    public function cancelPending(string $conversationId): void
    {
        ToolUse::query()->where('conversation_id', $conversationId)->where('status', CommandStatus::Pending)->update(['status' => CommandStatus::Cancelled]);
    }

    public function isUndecided(string $messageId): bool
    {
        return ToolUse::query()->where('message_id', $messageId)->whereIn('status', [CommandStatus::Pending, CommandStatus::Running])->exists();
    }

    public function hasRun(string $messageId): bool
    {
        return ToolUse::query()->where('message_id', $messageId)->whereNotIn('status', self::NOT_RUN)->exists();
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
        ToolUse::query()->where('message_id', $messageId)->whereIn('status', self::NOT_RUN)->delete();
    }

    public function deleteForConversation(string $conversationId): void
    {
        ToolUse::query()->where('conversation_id', $conversationId)->delete();
    }

    /**
     * @return Builder<ToolUse>
     */
    private function unattached(string $conversationId): Builder
    {
        return ToolUse::query()->where('conversation_id', $conversationId)->whereNull('message_id');
    }
}
