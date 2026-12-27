<?php

namespace App\Chat;

use App\Models\BrowserAction;
use App\Models\Command;
use App\Models\ConversationSummary;
use App\Models\DesktopAction;
use App\Models\FilePlan;
use App\Models\MemoryChange;
use App\Models\PermissionRequest;
use App\Models\ProviderModel;
use App\Models\SkillDraft;
use App\Models\ToolUse;
use App\Models\Upload;
use Illuminate\Database\Eloquent\Collection;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;

class ConversationPresenter
{
    public function __construct(private readonly Proposals $proposals) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function messages(Conversation $conversation): array
    {
        $messages = $conversation->messages()->orderBy('id')->get();
        $uploads = Upload::query()->where('conversation_id', $conversation->id)->get()->keyBy('path');
        $changes = MemoryChange::query()->where('conversation_id', $conversation->id)->with('memory')->orderBy('id')->get()->groupBy('message_id');
        $plans = FilePlan::query()->where('conversation_id', $conversation->id)->with('items')->orderBy('id')->get()->groupBy('message_id');
        $commands = Command::query()->where('conversation_id', $conversation->id)->orderBy('id')->get()->groupBy('message_id');
        $toolUses = ToolUse::query()->where('conversation_id', $conversation->id)->with('tool')->orderBy('id')->get()->groupBy('message_id');
        $browserActions = BrowserAction::query()->where('conversation_id', $conversation->id)->orderBy('id')->get()->groupBy('message_id');
        $desktopActions = DesktopAction::query()->where('conversation_id', $conversation->id)->orderBy('id')->get()->groupBy('message_id');
        $permissions = PermissionRequest::query()->where('conversation_id', $conversation->id)->with('folder')->orderBy('id')->get()->groupBy('message_id');
        $drafts = SkillDraft::query()->where('conversation_id', $conversation->id)->orderBy('id')->get()->groupBy('message_id');
        $sources = $this->sources($messages);
        $last = $messages->last();
        $summaries = ConversationSummary::query()->where('conversation_id', $conversation->id)->orderBy('id')->get()->groupBy('through_message_id');
        $names = ProviderModel::query()->with('provider')->get()->keyBy(fn (ProviderModel $model): string => "{$model->provider->sdkName()} {$model->model}");

        return $messages
            ->map(fn (ConversationMessage $message): array => [
                'id' => $message->id,
                'role' => $message->role,
                'text' => (string) $message->content,
                'model' => $names->get(($message->meta['provider'] ?? '').' '.($message->meta['model'] ?? ''))?->shortName() ?? $message->meta['model'] ?? null,
                'status' => match (true) {
                    $message->status === MessageStatus::Failed => 'failed',
                    ($message->meta['stopped'] ?? false) => 'stopped',
                    default => 'completed',
                },
                'error' => $message->status === MessageStatus::Failed ? ($message->meta['error'] ?? null) : null,
                'needs_settings' => $message->meta['needs_settings'] ?? false,
                'help_url' => $message->meta['help_url'] ?? null,
                'can_retry' => $message->is($last) && $message->status === MessageStatus::Failed && ! $this->proposals->hasRun($message->id),
                'can_resume' => $message->is($last) && $this->proposals->canResume($message) && ProviderModel::thatAnswered($message->meta) !== null,
                'attachments' => collect($message->attachments ?? [])
                    ->map(fn (array $file): array => $uploads->get($file['path'] ?? '')?->summary() ?? Upload::missingSummary($file['name'] ?? null))
                    ->values()->all(),
                'memory_changes' => $changes->get($message->id, collect())
                    ->map(fn (MemoryChange $change): array => $change->summary())->all(),
                'plans' => $plans->get($message->id, collect())
                    ->map(fn (FilePlan $plan): array => $plan->summary())->all(),
                'commands' => $commands->get($message->id, collect())
                    ->map(fn (Command $command): array => [
                        ...$command->summary(),
                        'awaits_sharing' => $message->is($last) && $message->status === MessageStatus::Paused && $command->awaitsSharing(),
                    ])->all(),
                'tool_uses' => $toolUses->get($message->id, collect())
                    ->map(fn (ToolUse $use): array => $use->summary())->all(),
                'browser_actions' => $browserActions->get($message->id, collect())
                    ->map(fn (BrowserAction $action): array => $action->summary())->all(),
                'desktop_actions' => $desktopActions->get($message->id, collect())
                    ->map(fn (DesktopAction $action): array => $action->summary())->all(),
                'permissions' => $permissions->get($message->id, collect())
                    ->map(fn (PermissionRequest $request): array => $request->summary())->all(),
                'skill_drafts' => $drafts->get($message->id, collect())
                    ->map(fn (SkillDraft $draft): array => $draft->summary())->all(),
                'thinking' => $message->meta['thinking'] ?? $this->earlierThinking($message),
                'files' => $message->meta['files'] ?? [],
                'skills' => array_column($message->meta['skills'] ?? [], 'name'),
                'sources' => collect($message->meta['sources'] ?? [])
                    ->map(fn (string $id): ?array => $sources->get($id)?->only(['id', 'title']))
                    ->filter()->values()->all(),
                // Ditampilkan di bawah pesan terakhir yang ikut diringkas.
                'summaries' => $summaries->get($message->id, collect())
                    ->map(fn (ConversationSummary $summary): array => $summary->only(['id', 'text', 'model', 'is_local', 'tokens_before', 'tokens_after']))->all(),
            ])->all();
    }

    /**
     * Pikiran jawaban lama hanya tersimpan di langkahnya, tanpa lamanya.
     *
     * @return array{text: string, seconds: null}|null
     */
    private function earlierThinking(ConversationMessage $message): ?array
    {
        $text = collect($message->steps ?? [])->pluck('reasoning')->filter()->implode("\n\n");

        return $text === '' ? null : ['text' => $text, 'seconds' => null];
    }

    /**
     * Percakapan lama yang dipakai menjawab. Yang sudah dihapus tidak ikut.
     *
     * @param  Collection<int, ConversationMessage>  $messages
     * @return Collection<string, Conversation>
     */
    private function sources(Collection $messages): Collection
    {
        $ids = $messages->flatMap(fn (ConversationMessage $message): array => $message->meta['sources'] ?? [])->unique();

        return $ids->isEmpty() ? new Collection : Conversation::query()->findMany($ids, ['id', 'title'])->keyBy('id');
    }

    /**
     * Model yang terakhir menjawab di percakapan ini, atau model bawaan kalau sudah tidak ada.
     */
    public function selectedModelId(?Conversation $conversation): ?int
    {
        return (ProviderModel::thatAnswered($this->lastMeta($conversation)) ?? ProviderModel::default())?->id;
    }

    /** Effort jawaban terakhir di percakapan ini, atau kosong kalau tidak tercatat. */
    public function selectedEffort(?Conversation $conversation): ?string
    {
        return $this->lastMeta($conversation)['effort'] ?? null;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function lastMeta(?Conversation $conversation): ?array
    {
        return $conversation?->messages()->where('role', 'assistant')->orderByDesc('id')->first()?->meta;
    }
}
