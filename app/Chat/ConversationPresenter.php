<?php

namespace App\Chat;

use App\Models\ProviderModel;
use App\Models\Upload;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;

class ConversationPresenter
{
    /**
     * @return list<array<string, mixed>>
     */
    public function messages(Conversation $conversation): array
    {
        $uploads = Upload::query()->where('conversation_id', $conversation->id)->get()->keyBy('path');

        return $conversation->messages()->orderBy('id')->get()
            ->map(fn (ConversationMessage $message): array => [
                'id' => $message->id,
                'role' => $message->role,
                'text' => (string) $message->content,
                'model' => $message->meta['model'] ?? null,
                'status' => match (true) {
                    $message->status === MessageStatus::Failed => 'failed',
                    ($message->meta['stopped'] ?? false) => 'stopped',
                    default => 'completed',
                },
                'error' => $message->status === MessageStatus::Failed ? ($message->meta['error'] ?? null) : null,
                'needs_settings' => $message->meta['needs_settings'] ?? false,
                'attachments' => collect($message->attachments ?? [])
                    ->map(fn (array $file): ?array => $uploads->get($file['path'] ?? '')?->summary())
                    ->filter()->values()->all(),
            ])->all();
    }

    /**
     * Model yang terakhir menjawab di percakapan ini, atau model bawaan kalau sudah tidak ada.
     */
    public function selectedModelId(?Conversation $conversation): ?int
    {
        $meta = $conversation?->messages()->where('role', 'assistant')->orderByDesc('id')->first()?->meta;

        if ($meta !== null && preg_match('/^provider-(\d+)$/', $meta['provider'] ?? '', $match) === 1) {
            $last = ProviderModel::usable()->where('provider_id', $match[1])->where('model', $meta['model'] ?? '')->first();
        }

        return ($last ?? ProviderModel::default())?->id;
    }
}
