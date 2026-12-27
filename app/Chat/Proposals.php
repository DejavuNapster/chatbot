<?php

namespace App\Chat;

use App\Browser\BrowserActionStore;
use App\Desktop\DesktopActionStore;
use App\Files\PlanStore;
use App\Mcp\ToolUseStore;
use App\Pc\CommandStore;
use App\Permissions\PermissionStore;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\ConversationMessage;

/**
 * Semua usulan di sebuah jawaban, apa pun jenisnya. Jawabannya baru dilanjutkan setelah semuanya diputuskan.
 */
class Proposals implements ProposalStore
{
    /** @var list<ProposalStore> */
    private readonly array $stores;

    public function __construct(PlanStore $plans, CommandStore $commands, ToolUseStore $toolUses, PermissionStore $permissions, BrowserActionStore $browserActions, DesktopActionStore $desktopActions)
    {
        $this->stores = [$plans, $commands, $toolUses, $permissions, $browserActions, $desktopActions];
    }

    /** Kalau semuanya ditolak, tidak ada hasil yang perlu dilaporkan ke model. */
    public function canResume(ConversationMessage $answer): bool
    {
        return $answer->status === MessageStatus::Paused && $this->hasRun($answer->id) && ! $this->isUndecided($answer->id);
    }

    public function cancelPending(string $conversationId): void
    {
        foreach ($this->stores as $store) {
            $store->cancelPending($conversationId);
        }
    }

    public function isUndecided(string $messageId): bool
    {
        return array_any($this->stores, fn (ProposalStore $store): bool => $store->isUndecided($messageId));
    }

    public function hasRun(string $messageId): bool
    {
        return array_any($this->stores, fn (ProposalStore $store): bool => $store->hasRun($messageId));
    }

    public function hasUnattached(string $conversationId): bool
    {
        return array_any($this->stores, fn (ProposalStore $store): bool => $store->hasUnattached($conversationId));
    }

    public function attach(string $conversationId, string $messageId): void
    {
        foreach ($this->stores as $store) {
            $store->attach($conversationId, $messageId);
        }
    }

    public function discard(string $messageId): void
    {
        foreach ($this->stores as $store) {
            $store->discard($messageId);
        }
    }

    public function deleteForConversation(string $conversationId): void
    {
        foreach ($this->stores as $store) {
            $store->deleteForConversation($conversationId);
        }
    }
}
