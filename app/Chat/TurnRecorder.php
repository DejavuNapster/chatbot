<?php

namespace App\Chat;

use App\Ai\ChatAgent;
use App\Ai\TranslatedError;
use App\Files\TurnFiles;
use App\Memory\MemoryStore;
use App\Memory\TurnMemory;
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
    public function __construct(
        private readonly ConversationStore $store,
        private readonly MemoryStore $memories,
        private readonly Proposals $proposals,
    ) {}

    public function openConversation(User $user, string $firstMessage): string
    {
        return $this->store->storeConversation(
            Conversation::participantType($user),
            Conversation::participantKey($user),
            Str::limit(Str::squish($firstMessage), (int) config('chat.title_length'), '…'),
        );
    }

    public function lastMessageId(string $conversationId): ?string
    {
        return ConversationMessage::query()->where('conversation_id', $conversationId)->max('id');
    }

    /**
     * Jawabannya sudah disimpan SDK. Yang ditambahkan di sini adalah hal yang tidak diketahui SDK.
     */
    public function recordCompleted(PendingTurn $turn, ?string $messageId, TurnMemory $memory, TurnFiles $files): void
    {
        $answer = ConversationMessage::query()->find($messageId);

        if ($answer === null) {
            return;
        }

        DB::transaction(function () use ($turn, $answer, $memory, $files): void {
            $answer->update(['meta' => [...$answer->meta, ...$this->meta($turn, $memory, $files)]]);
            $this->attach($turn, $answer->id);
        });
    }

    public function recordStopped(PendingTurn $turn, string $partial, TurnMemory $memory, TurnFiles $files): void
    {
        DB::transaction(function () use ($turn, $partial, $memory, $files): void {
            $this->proposals->cancelPending($turn->conversationId);

            if ($turn->resumes !== null) {
                $this->updateResumed($turn, $partial, MessageStatus::Completed, $memory, $files, ['stopped' => true]);

                return;
            }

            $this->storeUserMessage($turn);

            // Jawaban kosong tetap disimpan kalau ada yang perlu ditampilkan di bawahnya.
            if ($partial !== '' || $this->memories->hasUnattached($turn->conversationId) || $this->proposals->hasUnattached($turn->conversationId)) {
                $this->storeAnswer($turn, $partial, MessageStatus::Completed, $memory, $files, ['stopped' => true]);
            }
        });
    }

    /**
     * @param  ?string  $lastMessageId  pesan terakhir sebelum giliran ini dimulai
     */
    public function recordFailed(PendingTurn $turn, string $partial, TranslatedError $error, TurnMemory $memory, TurnFiles $files, ?string $lastMessageId): void
    {
        $problem = ['error' => $error->message, 'needs_settings' => $error->needsSettings];

        DB::transaction(function () use ($turn, $partial, $problem, $memory, $files, $lastMessageId): void {
            $this->proposals->cancelPending($turn->conversationId);

            if ($turn->resumes !== null) {
                $this->updateResumed($turn, $partial, MessageStatus::Failed, $memory, $files, $problem);

                return;
            }

            // Kalau alat sempat berjalan, SDK sudah menyimpan giliran gagal ini dengan caranya sendiri.
            ConversationMessage::query()
                ->where('conversation_id', $turn->conversationId)
                ->where('id', '>', (string) $lastMessageId)
                ->delete();

            $this->storeUserMessage($turn);
            $this->storeAnswer($turn, $partial, MessageStatus::Failed, $memory, $files, $problem);
        });
    }

    /**
     * Hapus giliran terakhir kalau gagal, lalu kembalikan isinya untuk dikirim ulang.
     * Giliran yang sudah mengubah file atau menjalankan perintah tidak bisa diulang.
     *
     * @return array{text: string, uploads: Collection<int, Upload>}|null
     */
    public function takeBackFailedTurn(string $conversationId): ?array
    {
        [$answer, $question] = ConversationMessage::query()
            ->where('conversation_id', $conversationId)
            ->orderByDesc('id')->limit(2)->get()->pad(2, null)->all();

        if ($answer?->status !== MessageStatus::Failed || $question?->role !== 'user' || $this->proposals->hasRun($answer->id)) {
            return null;
        }

        $paths = array_column($question->attachments ?? [], 'path');
        $uploads = Upload::query()->whereIn('path', $paths)->get()
            ->sortBy(fn (Upload $upload) => array_search($upload->path, $paths, true))->values();

        ConversationMessage::query()->whereKey([$answer->id, $question->id])->delete();
        $this->memories->detach($answer->id);
        $this->proposals->discard($answer->id);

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
    private function storeAnswer(PendingTurn $turn, string $text, MessageStatus $status, TurnMemory $memory, TurnFiles $files, array $meta): void
    {
        $answer = ConversationMessage::query()->create([
            'id' => (string) Str::uuid7(),
            'conversation_id' => $turn->conversationId,
            'participant_type' => Conversation::participantType($turn->user),
            'participant_id' => Conversation::participantKey($turn->user),
            'agent' => ChatAgent::class,
            'role' => 'assistant',
            'content' => $text,
            'attachments' => [],
            'steps' => [],
            'usage' => [],
            'meta' => ['provider' => $turn->model->provider->sdkName(), ...$this->meta($turn, $memory, $files), ...$meta],
            'status' => $status,
        ]);

        $this->attach($turn, $answer->id);
        $this->touch($turn);
    }

    /**
     * Tambahkan lanjutannya ke jawaban yang tadi dijeda. Pertanyaannya sudah tersimpan sejak awal.
     *
     * @param  array<string, mixed>  $meta
     */
    private function updateResumed(PendingTurn $turn, string $text, MessageStatus $status, TurnMemory $memory, TurnFiles $files, array $meta): void
    {
        // Diambil ulang karena SDK bisa saja sudah mengubahnya. Yang dipertahankan adalah isi sebelum dilanjutkan.
        ConversationMessage::query()->findOrFail($turn->resumes->id)->update([
            'content' => implode("\n\n", array_filter([(string) $turn->resumes->content, $text], filled(...))),
            'status' => $status,
            'meta' => [...$turn->resumes->meta, ...$this->meta($turn, $memory, $files), ...$meta],
        ]);

        $this->attach($turn, $turn->resumes->id);
        $this->touch($turn);
    }

    /** Tampilkan perubahan ingatan dan usulan dari giliran ini di bawah jawabannya. */
    private function attach(PendingTurn $turn, string $answerId): void
    {
        $this->memories->attach($turn->conversationId, $answerId);
        $this->proposals->attach($turn->conversationId, $answerId);
    }

    private function touch(PendingTurn $turn): void
    {
        Conversation::query()->whereKey($turn->conversationId)->update(['updated_at' => now()]);
    }

    /**
     * @return array{model: string, local: bool, sources: list<string>, files: list<string>, used_files: bool, secret: bool}
     */
    private function meta(PendingTurn $turn, TurnMemory $memory, TurnFiles $files): array
    {
        return [
            // SDK mencatat nama yang dilaporkan server, yang bisa berbeda dari model yang dipilih pengguna.
            'model' => $turn->model->model,
            // Menentukan apakah percakapan ini boleh ditemukan model online nanti.
            'local' => $memory->isLocal,
            'sources' => $memory->sources(),
            ...$files->meta(),
        ];
    }
}
