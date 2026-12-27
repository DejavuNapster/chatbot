<?php

namespace App\Permissions;

use App\Chat\ProposalStore;
use App\Chat\TurnContext;
use App\Models\Folder;
use App\Models\PermissionRequest;
use App\Models\Setting;
use App\Pc\PcAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Responses\Data\ToolCall;

class PermissionStore implements ProposalStore
{
    public function propose(TurnContext $turn, ToolCall $call, PermissionKind $kind, string $reason, ?Folder $folder): PermissionRequest
    {
        return PermissionRequest::query()->create([
            'conversation_id' => $turn->files->conversationId,
            'tool_call_id' => $call->id,
            'kind' => $kind,
            'reason' => $reason,
            'folder_id' => $folder?->id,
            'folder_name' => $folder?->name,
            'read' => $turn->materials(),
            'is_local' => $turn->isLocal,
            'status' => PermissionStatus::Pending,
        ]);
    }

    /**
     * Buka izinnya, hanya seluas yang dibutuhkan model yang memintanya.
     *
     * @param  ?array{name: string, path: string, can_write: bool, local_only: bool}  $newFolder  untuk PermissionKind::NewFolder
     * @return bool salah kalau permintaannya sudah tidak menunggu
     */
    public function grant(PermissionRequest $request, ?array $newFolder = null): bool
    {
        return DB::transaction(function () use ($request, $newFolder): bool {
            if (! $this->decide($request, PermissionStatus::Granted)) {
                return false;
            }

            match ($request->kind) {
                PermissionKind::Commands => Setting::setCommandAccess($this->widened(Setting::commandAccess(), $request->is_local)),
                PermissionKind::PcStatus => Setting::setPcAccess($this->widened(Setting::pcAccess(), $request->is_local)),
                PermissionKind::WriteFolder => $request->folder->update(['can_write' => true]),
                PermissionKind::NewFolder => $this->register($request, $newFolder),
            };

            return true;
        });
    }

    public function decline(PermissionRequest $request): void
    {
        $this->decide($request, PermissionStatus::Declined);
    }

    public function cancelPending(string $conversationId): void
    {
        PermissionRequest::query()->where('conversation_id', $conversationId)->where('status', PermissionStatus::Pending)->update(['status' => PermissionStatus::Cancelled]);
    }

    public function isUndecided(string $messageId): bool
    {
        return PermissionRequest::query()->where('message_id', $messageId)->where('status', PermissionStatus::Pending)->exists();
    }

    public function hasRun(string $messageId): bool
    {
        return PermissionRequest::query()->where('message_id', $messageId)->where('status', PermissionStatus::Granted)->exists();
    }

    public function hasUnattached(string $conversationId): bool
    {
        return $this->unattached($conversationId)->exists();
    }

    public function attach(string $conversationId, string $messageId): void
    {
        $this->unattached($conversationId)->update(['message_id' => $messageId]);
    }

    /** Izinnya sendiri tetap berlaku, dan bisa dilihat atau dicabut di pengaturannya. */
    public function discard(string $messageId): void
    {
        PermissionRequest::query()->where('message_id', $messageId)->delete();
    }

    public function deleteForConversation(string $conversationId): void
    {
        PermissionRequest::query()->where('conversation_id', $conversationId)->delete();
    }

    private function decide(PermissionRequest $request, PermissionStatus $status): bool
    {
        return PermissionRequest::query()->whereKey($request->id)->where('status', PermissionStatus::Pending)->update(['status' => $status]) === 1;
    }

    private function widened(PcAccess $current, bool $isLocal): PcAccess
    {
        return match (true) {
            $current->allows($isLocal) => $current,
            $isLocal => PcAccess::Local,
            default => PcAccess::All,
        };
    }

    /**
     * @param  array{name: string, path: string, can_write: bool, local_only: bool}  $details
     */
    private function register(PermissionRequest $request, array $details): void
    {
        $folder = Folder::query()->create($details);
        PermissionRequest::query()->whereKey($request->id)->update(['folder_id' => $folder->id, 'folder_name' => $folder->name]);
    }

    /**
     * @return Builder<PermissionRequest>
     */
    private function unattached(string $conversationId): Builder
    {
        return PermissionRequest::query()->where('conversation_id', $conversationId)->whereNull('message_id');
    }
}
