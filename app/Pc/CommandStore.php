<?php

namespace App\Pc;

use App\Chat\ProposalStore;
use App\Models\Command;
use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Responses\Data\ToolCall;

class CommandStore implements ProposalStore
{
    private const NOT_RUN = [CommandStatus::Pending, CommandStatus::Declined, CommandStatus::Cancelled];

    /**
     * @param  list<CommandRisk>  $risks
     */
    public function propose(TurnCommands $turn, ToolCall $call, string $command, string $purpose, string $folder, array $risks): Command
    {
        return Command::query()->create([
            'conversation_id' => $turn->files->conversationId,
            'tool_call_id' => $call->id,
            'arguments' => $call->arguments,
            'command' => $command,
            'purpose' => $purpose,
            'folder' => $folder,
            'risks' => $risks,
            'is_local' => $turn->files->isLocal,
            'status' => CommandStatus::Pending,
        ]);
    }

    public function decline(Command $command): void
    {
        $this->move($command, CommandStatus::Pending, CommandStatus::Declined);
    }

    /** Prosesnya dihentikan oleh CommandRunner, yang memeriksa keadaan ini selama berjalan. */
    public function requestStop(Command $command): void
    {
        $this->move($command, CommandStatus::Running, CommandStatus::Stopping);
    }

    /** Keputusan pertama yang berlaku, karena hasil yang sudah terkirim tidak bisa ditarik lagi. */
    public function share(Command $command, bool $isShared): void
    {
        $this->awaitingSharing()->whereKey($command->id)->update(['is_shared' => $isShared]);
    }

    public function cancelPending(string $conversationId): void
    {
        Command::query()->where('conversation_id', $conversationId)->where('status', CommandStatus::Pending)->update(['status' => CommandStatus::Cancelled]);
        $this->awaitingSharing()->where('conversation_id', $conversationId)->update(['is_shared' => false]);
    }

    public function isUndecided(string $messageId): bool
    {
        return Command::query()->where('message_id', $messageId)->whereIn('status', [CommandStatus::Pending, CommandStatus::Running, CommandStatus::Stopping])->exists()
            || $this->awaitingSharing()->where('message_id', $messageId)->exists();
    }

    public function hasRun(string $messageId): bool
    {
        return Command::query()->where('message_id', $messageId)->whereNotIn('status', self::NOT_RUN)->exists();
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
        Command::query()->where('message_id', $messageId)->whereIn('status', self::NOT_RUN)->delete();
    }

    /** Perintah yang masih berjalan ikut berhenti, karena CommandRunner tidak menemukan catatannya lagi. */
    public function deleteForConversation(string $conversationId): void
    {
        Command::query()->where('conversation_id', $conversationId)->delete();
    }

    private function move(Command $command, CommandStatus $from, CommandStatus $to): void
    {
        Command::query()->whereKey($command->id)->where('status', $from)->update(['status' => $to]);
    }

    /**
     * @return Builder<Command>
     */
    private function awaitingSharing(): Builder
    {
        return Command::query()->whereIn('status', CommandStatus::ended())->where('is_local', false)->whereNull('is_shared');
    }

    /**
     * @return Builder<Command>
     */
    private function unattached(string $conversationId): Builder
    {
        return Command::query()->where('conversation_id', $conversationId)->whereNull('message_id');
    }
}
