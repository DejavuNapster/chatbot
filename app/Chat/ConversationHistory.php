<?php

namespace App\Chat;

use Illuminate\Support\Collection;
use Laravel\Ai\Files\File;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Models\ConversationMessage;

/**
 * Menyusun riwayat percakapan untuk model. Panggilan dan hasil alat lama tidak ikut,
 * supaya kutipan dan isi file dari model lokal tidak terkirim saat pengguna berganti ke model online.
 */
class ConversationHistory
{
    private const WITHHELD = '(Jawaban ini memakai data yang hanya boleh dibaca model lokal, jadi isinya tidak dikirim ke model ini.)';

    /**
     * @return list<Message>
     */
    public function messages(string $conversationId, int $limit, bool $isLocal): array
    {
        return $this->rows($conversationId, $limit)
            ->map(fn (ConversationMessage $row): ?Message => $row->role === 'user' ? $this->question($row) : $this->answer($row, $isLocal))
            ->filter()->values()->all();
    }

    /**
     * @return Collection<int, ConversationMessage>
     */
    private function rows(string $conversationId, int $limit): Collection
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversationId)
            ->orderByDesc('id')->limit($limit)->get()
            ->reverse()->values();
    }

    private function question(ConversationMessage $row): UserMessage
    {
        return new UserMessage((string) $row->content, collect($row->attachments ?? [])->map(File::fromArray(...))->filter()->values());
    }

    private function answer(ConversationMessage $row, bool $isLocal): ?AssistantMessage
    {
        $text = ! $isLocal && ($row->meta['secret'] ?? false) ? self::WITHHELD : (string) $row->content;

        return $text === '' ? null : new AssistantMessage($text);
    }
}
