<?php

namespace App\Ai;

use App\Models\Upload;
use Closure;
use Illuminate\Support\Collection;
use Laravel\Ai\Files\Image;
use Laravel\Ai\Files\StoredDocument;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\MessageRole;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\PendingStep;
use Laravel\Ai\ToolChoice;

/**
 * Menyesuaikan pesan sebelum dikirim ke model. Pesan yang tersimpan di database tidak berubah.
 */
class PrepareMessagesForModel
{
    private const UNANSWERED = '(Pesan ini tidak sempat dijawab karena dihentikan atau gagal.)';

    public function __construct(private readonly bool $supportsImages) {}

    public function handle(PendingStep $step, Closure $next): mixed
    {
        $prepared = $step->withMessages($this->prepare($step->messages));

        // SDK tidak menjalankan alat di langkah terakhir. Tanpa kalimat ini, sebagian model lokal
        // menulis panggilan alatnya sebagai teks jawaban, atau tidak menjawab sama sekali.
        if ($step->isFinalStep && $step->tools !== []) {
            $prepared = $prepared->withToolChoice(ToolChoice::none)
                ->withInstructions($step->instructions."\nAlat tidak bisa dipakai lagi. Jawab pengguna sekarang dengan yang sudah kamu ketahui.");
        }

        return $next($prepared);
    }

    /**
     * @param  array<int, Message>  $messages
     * @return list<Message>
     */
    public function prepare(array $messages): array
    {
        $messages = $this->withoutPastToolCalls($messages);
        $texts = $this->documentTexts($messages);
        $prepared = [];

        foreach ($messages as $message) {
            if ($message->role !== MessageRole::User) {
                $prepared[] = $message;

                continue;
            }

            // Tanpa penanda ini, model mengerjakan lagi pertanyaan yang sudah dihentikan.
            // Sebagian model lokal juga menolak dua pesan pengguna berturut-turut.
            if (end($prepared) instanceof UserMessage) {
                $prepared[] = new AssistantMessage(self::UNANSWERED);
            }

            $prepared[] = $this->inline($message, $texts);
        }

        return $prepared;
    }

    /**
     * Buang panggilan dan hasil alat dari giliran sebelumnya. Kutipan percakapan lokal
     * tidak boleh ikut terkirim saat pengguna berganti ke model online.
     *
     * @param  array<int, Message>  $messages
     * @return list<Message>
     */
    private function withoutPastToolCalls(array $messages): array
    {
        $messages = array_values($messages);
        $current = array_key_last(array_filter($messages, fn (Message $message): bool => $message->role === MessageRole::User)) ?? 0;
        $kept = [];

        foreach (array_slice($messages, 0, $current) as $message) {
            if ($message->role === MessageRole::User) {
                $kept[] = $message;

                continue;
            }

            if ($message instanceof ToolResultMessage || blank($message->content)) {
                continue;
            }

            // Satu jawaban yang memakai alat tersimpan sebagai beberapa potong. Tanpa alatnya, potongan itu satu pesan.
            $earlier = end($kept) instanceof AssistantMessage ? array_pop($kept)->content."\n\n" : '';
            $kept[] = new AssistantMessage($earlier.$message->content);
        }

        return [...$kept, ...array_slice($messages, $current)];
    }

    /**
     * @param  Collection<string, string|null>  $texts
     */
    private function inline(Message $message, Collection $texts): UserMessage
    {
        $attachments = $message instanceof UserMessage ? $message->attachments : collect();
        $kept = [];
        $before = [];

        foreach ($attachments as $attachment) {
            if ($attachment instanceof StoredDocument) {
                $before[] = "[Dokumen: {$attachment->name()}]\n".($texts[$attachment->path] ?? '(isi dokumen tidak tersedia)')."\n[Akhir dokumen]";
            } elseif ($attachment instanceof Image && ! $this->supportsImages) {
                $before[] = "[gambar: {$attachment->name()}]";
            } else {
                $kept[] = $attachment;
            }
        }

        return new UserMessage(implode("\n\n", [...$before, (string) $message->content]), $kept);
    }

    /**
     * @param  array<int, Message>  $messages
     * @return Collection<string, string|null>
     */
    private function documentTexts(array $messages): Collection
    {
        $paths = collect($messages)
            ->whereInstanceOf(UserMessage::class)
            ->flatMap(fn (UserMessage $message) => $message->attachments->whereInstanceOf(StoredDocument::class)->pluck('path'))
            ->unique();

        return $paths->isEmpty()
            ? collect()
            : Upload::query()->whereIn('path', $paths)->pluck('extracted_text', 'path');
    }
}
