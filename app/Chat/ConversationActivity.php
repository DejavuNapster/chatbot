<?php

namespace App\Chat;

use App\Browser\BrowserRunner;
use App\Desktop\DesktopRunner;
use App\Files\PlanRunner;
use App\Files\PlanStatus;
use App\Mcp\ToolUseRunner;
use App\Models\BrowserAction;
use App\Models\Command;
use App\Models\DesktopAction;
use App\Models\FilePlan;
use App\Models\ToolUse;
use App\Pc\CommandRunner;
use App\Pc\CommandStatus;
use Laravel\Ai\Models\Conversation;

/**
 * Memeriksa apakah sebuah percakapan masih bekerja. Selama itu, isinya tidak boleh dihapus.
 */
class ConversationActivity
{
    public const BUSY = 'Percakapan ini masih bekerja. Tunggu sampai selesai atau hentikan dulu.';

    public function __construct(
        private readonly TurnRegistry $turns,
        private readonly PlanRunner $planRunner,
        private readonly CommandRunner $commandRunner,
        private readonly ToolUseRunner $toolUseRunner,
        private readonly BrowserRunner $browserRunner,
        private readonly DesktopRunner $desktopRunner,
    ) {}

    public function isAnyBusy(): bool
    {
        return Conversation::query()->pluck('id')->contains($this->isBusy(...));
    }

    public function isBusy(string $conversationId): bool
    {
        // Yang tertinggal karena aplikasi mati tidak boleh menghalangi selamanya.
        $this->planRunner->recover($conversationId);
        $this->commandRunner->recover($conversationId);
        $this->toolUseRunner->recover($conversationId);
        $this->browserRunner->recover($conversationId);
        $this->desktopRunner->recover($conversationId);

        return $this->turns->active($conversationId) !== null
            || FilePlan::query()->where('conversation_id', $conversationId)->where('status', PlanStatus::Running)->exists()
            || Command::query()->where('conversation_id', $conversationId)->whereIn('status', [CommandStatus::Running, CommandStatus::Stopping])->exists()
            || ToolUse::query()->where('conversation_id', $conversationId)->where('status', CommandStatus::Running)->exists()
            || BrowserAction::query()->where('conversation_id', $conversationId)->where('status', CommandStatus::Running)->exists()
            || DesktopAction::query()->where('conversation_id', $conversationId)->where('status', CommandStatus::Running)->exists();
    }
}
