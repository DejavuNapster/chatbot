<?php

namespace App\Memory;

use App\Skills\SkillCall;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;

/**
 * Mencari pesan dan jawaban di percakapan lama.
 */
class ConversationSearch
{
    private const MAX_WORDS = 8;

    private const MAX_EXCERPTS = 5;

    private const QUESTION_LENGTH = 300;

    private const ANSWER_LENGTH = 700;

    /**
     * @param  bool  $isLocal  salah kalau hasilnya akan dikirim ke model online
     * @return list<array{conversation_id: string, title: string, date: string, question: string, answer: string, secret: bool}>
     */
    public function search(string $keywords, string $except, bool $isLocal): array
    {
        $words = array_slice(Keywords::from($keywords), 0, self::MAX_WORDS);

        if ($words === []) {
            return [];
        }

        $excerpts = [];
        $shareable = $isLocal ? strval(...) : SkillCall::hideLocal(...);

        foreach ($this->matches($words, $except, $isLocal) as $message) {
            [$question, $answer] = $this->turn($message);

            if (! $isLocal && ($answer?->meta['secret'] ?? false)) {
                $answer = null;
            }

            // Pertanyaan dan jawabannya bisa sama-sama cocok, tetapi cukup dikutip sekali.
            $excerpts[$question?->id ?? $message->id] ??= [
                'conversation_id' => $message->conversation_id,
                'title' => $shareable((string) Conversation::query()->whereKey($message->conversation_id)->value('title')),
                'date' => Carbon::parse($message->created_at)->locale('id')->translatedFormat('j F Y'),
                'question' => $this->excerpt($shareable((string) $question?->content), $words, self::QUESTION_LENGTH),
                'answer' => $this->excerpt((string) $answer?->content, $words, self::ANSWER_LENGTH),
                'secret' => $answer?->meta['secret'] ?? false,
            ];
        }

        return array_values($excerpts);
    }

    /**
     * @param  non-empty-list<string>  $words
     * @return iterable<int, ConversationMessage>
     */
    private function matches(array $words, string $except, bool $isLocal): iterable
    {
        // Kata hanya berisi huruf dan angka, jadi tidak ada tanda khusus LIKE yang perlu diamankan.
        $score = implode(' + ', array_fill(0, count($words), '(content like ?)'));
        $patterns = array_map(fn (string $word): string => "%{$word}%", $words);

        return ConversationMessage::query()
            ->where('conversation_id', '!=', $except)
            ->when(! $isLocal, fn (Builder $query) => $query
                ->whereExists($this->answeredOnlineLater(...))
                // Jawaban dari folder khusus lokal ditahan juga di riwayat, jadi belum pernah terkirim.
                ->where(fn (Builder $query) => $query->whereNull('meta->secret')->orWhere('meta->secret', false)))
            ->whereRaw("({$score}) >= ?", [...$patterns, (int) ceil(count($words) / 2)])
            ->orderByRaw("({$score}) desc", $patterns)
            ->orderByDesc('id')
            ->limit(self::MAX_EXCERPTS)
            ->get();
    }

    /**
     * Pesan ini sudah pernah terkirim ke model online, karena sesudahnya ada jawaban dari model online.
     */
    private function answeredOnlineLater(QueryBuilder $query): void
    {
        $query->from('agent_conversation_messages as sent')
            ->whereColumn('sent.conversation_id', 'agent_conversation_messages.conversation_id')
            ->whereColumn('sent.id', '>=', 'agent_conversation_messages.id')
            ->where('sent.role', 'assistant')
            ->whereIn('sent.status', [MessageStatus::Completed->value, MessageStatus::Paused->value])
            ->where('sent.meta->local', false);
    }

    /**
     * @return array{?ConversationMessage, ?ConversationMessage} pertanyaan dan jawabannya
     */
    private function turn(ConversationMessage $message): array
    {
        $isQuestion = $message->role === 'user';

        $other = ConversationMessage::query()
            ->where('conversation_id', $message->conversation_id)
            ->where('id', $isQuestion ? '>' : '<', $message->id)
            ->orderBy('id', $isQuestion ? 'asc' : 'desc')
            ->first();

        // Pesan yang tidak sempat dijawab diikuti pesan pengguna lagi, bukan jawaban.
        $other = $other?->role === $message->role ? null : $other;

        return $isQuestion ? [$message, $other] : [$other, $message];
    }

    /**
     * @param  list<string>  $words
     */
    private function excerpt(string $text, array $words, int $length): string
    {
        if (mb_strlen($text) <= $length) {
            return $text;
        }

        $positions = array_filter(array_map(fn (string $word): int|false => mb_stripos($text, $word), $words), is_int(...));
        $start = max(0, ($positions === [] ? 0 : min($positions)) - intdiv($length, 3));

        return ($start > 0 ? '…' : '').mb_substr($text, $start, $length).($start + $length < mb_strlen($text) ? '…' : '');
    }
}
