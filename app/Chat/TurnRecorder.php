<?php

namespace App\Chat;

use App\Ai\ChatAgent;
use App\Ai\TranslatedError;
use App\Models\ProviderModel;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\ConversationStore;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;

/**
 * Menyimpan hal yang tidak disimpan SDK: percakapan baru tanpa judul buatan AI,
 * jawaban yang dihentikan, dan giliran yang gagal.
 */
class TurnRecorder
{
    public function __construct(private readonly ConversationStore $store) {}

    public function openConversation(User $user, string $firstMessage): string
    {
        return $this->store->storeConversation(
            Conversation::participantType($user),
            Conversation::participantKey($user),
            Str::limit(Str::squish($firstMessage), (int) config('chat.title_length'), '…'),
        );
    }

    /**
     * SDK mencatat nama model yang dilaporkan server, yang bisa berbeda dari model yang dipilih pengguna.
     */
    public function rememberChosenModel(?string $messageId, ProviderModel $model): void
    {
        $answer = ConversationMessage::query()->find($messageId);

        $answer?->update(['meta' => [...$answer->meta, 'model' => $model->model, 'local' => $model->provider->is_local]]);
    }

    public function recordStopped(PendingTurn $turn, string $partial): void
    {
        DB::transaction(function () use ($turn, $partial): void {
            $this->storeUserMessage($turn);

            if ($partial !== '') {
                $this->storeAnswer($turn, $partial, MessageStatus::Completed, ['stopped' => true]);
            }
        });
    }

    public function recordFailed(PendingTurn $turn, string $partial, TranslatedError $error): void
    {
        DB::transaction(function () use ($turn, $partial, $error): void {
            $this->storeUserMessage($turn);
            $this->storeAnswer($turn, $partial, MessageStatus::Failed, [
                'error' => $error->message,
                'needs_settings' => $error->needsSettings,
            ]);
        });
    }

    /**
     * Hapus giliran terakhir kalau gagal, lalu kembalikan isinya untuk dikirim ulang.
     *
     * @return array{text: string, uploads: Collection<int, Upload>}|null
     */
    public function takeBackFailedTurn(string $conversationId): ?array
    {
        [$answer, $question] = ConversationMessage::query()
            ->where('conversation_id', $conversationId)
            ->orderByDesc('id')->limit(2)->get()->pad(2, null)->all();

        if ($answer?->status !== MessageStatus::Failed || $question?->role !== 'user') {
            return null;
        }

        $paths = array_column($question->attachments ?? [], 'path');
        $uploads = Upload::query()->whereIn('path', $paths)->get()
            ->sortBy(fn (Upload $upload) => array_search($upload->path, $paths, true))->values();

        ConversationMessage::query()->whereKey([$answer->id, $question->id])->delete();

        return ['text' => (string) $question->content, 'uploads' => $uploads];
    }

    private function storeUserMessage(PendingTurn $turn): void
    {
        $this->store->storeUserMessage(
            $turn->conversationId,
            Conversation::participantType($turn->user),
            Conversation::participantKey($turn->user),
            ChatAgent::class,
            new UserMessage($turn->text, $turn->attachments()),
        );
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    private function storeAnswer(PendingTurn $turn, string $text, MessageStatus $status, array $meta): void
    {
        ConversationMessage::query()->create([
            'id' => (string) Str::uuid7(),
            'conversation_id' => $turn->conversationId,
            'participant_type' => Conversation::participantType($turn->user),
            'participant_id' => Conversation::participantKey($turn->user),
            'agent' => ChatAgent::class,
            'role' => 'assistant',
            'content' => $text,
            'attachments' => [],
            // SDK menyusun riwayat dari `steps`, bukan dari `content`.
            'steps' => [['content' => $text, 'tool_calls' => [], 'reasoning' => '', 'replay_blocks' => [], 'provider_tool_calls' => []]],
            'usage' => [],
            'meta' => [
                'provider' => $turn->model->provider->sdkName(),
                'model' => $turn->model->model,
                'local' => $turn->model->provider->is_local,
                ...$meta,
            ],
            'status' => $status,
        ]);

        Conversation::query()->whereKey($turn->conversationId)->update(['updated_at' => now()]);
    }
}
