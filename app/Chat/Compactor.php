<?php

namespace App\Chat;

use App\Ai\PrepareMessagesForModel;
use App\Ai\ProviderRegistry;
use App\Ai\SummaryAgent;
use App\Models\ConversationSummary;
use App\Models\ProviderModel;
use App\Models\ServerTool;
use App\Programs\AccountPrograms;
use App\Programs\ProgramPrompt;
use Closure;
use Generator;
use Illuminate\Support\Collection;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Streaming\Events\TextDelta;
use RuntimeException;

/**
 * Mengganti bagian awal percakapan dengan ringkasannya, supaya percakapannya tetap muat di konteks model.
 */
class Compactor
{
    /** Kalau ukuran konteks modelnya tidak diketahui. */
    private const CAUTIOUS_WINDOW = 32_000;

    public function __construct(
        private readonly ConversationHistory $history,
        private readonly ContextMeter $meter,
        private readonly ProviderRegistry $registry,
        private readonly AccountPrograms $programs,
    ) {}

    /**
     * Pesan yang akan diringkas. Pesan-pesan terakhir tidak termasuk, dan pemotongannya selalu di awal pesan pengguna.
     *
     * @return Collection<int, ConversationMessage>
     */
    public function older(PendingTurn $turn, PromptSize $size, ?int $window): Collection
    {
        $isLocal = $turn->model->provider->is_local;
        $rows = $this->history->rows($turn->conversationId, $isLocal);
        $room = ($window ?? self::CAUTIOUS_WINDOW) * config('chat.context.kept_share') / $size->rate->perCharacter;
        $start = $rows->count();

        foreach ($rows->reverse()->take(config('chat.context.kept_messages')) as $index => $row) {
            $room -= ContextMeter::characters($this->readable(collect([$row]), $isLocal));

            if ($room < 0) {
                break;
            }

            $start = $row->role === 'user' ? $index : $start;
        }

        return $rows->take($start);
    }

    /**
     * Ringkas dengan model yang sedang dipilih. Kegagalannya dilempar sebagai exception.
     *
     * @param  Closure(): bool  $isStopped
     * @return Generator<int, array<string, mixed>, mixed, bool> benar kalau ada ringkasan baru
     */
    public function compact(PendingTurn $turn, PromptSize $size, ?int $window, Closure $isStopped): Generator
    {
        $older = $this->older($turn, $size, $window);

        if ($older->isEmpty()) {
            return false;
        }

        $isLocal = $turn->model->provider->is_local;
        $text = (string) ConversationSummary::latestFor($turn->conversationId, $isLocal)?->text;
        $parts = $this->parts($older, $isLocal, $size, $window);

        foreach ($parts as $number => $part) {
            yield ['type' => 'compacting', 'step' => $number + 1, 'steps' => count($parts)];

            $question = implode("\n\n", [
                ...$text === '' ? [] : ["Ringkasan sebelumnya:\n{$text}"],
                "Percakapan yang harus diringkas:\n{$part}",
                '(Akhir percakapan. Tulis ringkasannya sekarang.)',
            ]);
            $text = yield from $this->write($turn->model, $question, $isStopped);

            if ($text === null) {
                return false;
            }
        }

        $summary = new ConversationSummary([
            'conversation_id' => $turn->conversationId,
            'through_message_id' => $older->last()->id,
            'model' => $turn->model->shortName(),
            'is_local' => $isLocal,
            'text' => $text,
            'tokens_before' => $size->tokens,
            'tokens_after' => 0,
        ]);
        $summary->save();
        $summary->update(['tokens_after' => $this->meter->measure($turn, TurnContext::for($turn))->tokens]);

        return true;
    }

    /**
     * @return Generator<int, array<string, mixed>, mixed, ?string> kosong kalau dihentikan pengguna
     */
    private function write(ProviderModel $model, string $question, Closure $isStopped): Generator
    {
        // Meringkas tidak perlu berpikir panjang. Urutannya dari yang paling ringan.
        $effort = $model->efforts?->first();
        $agent = new SummaryAgent($model, $effort);
        $program = $this->programs->for($model->provider->driver);
        $answer = $program?->answer($agent->instructions(), $model->model, ProgramPrompt::content([new UserMessage($question)]), effort: $effort);
        $text = '';

        try {
            $stream = $answer ?? $agent->stream(
                $question, provider: $this->registry->register($model->provider), model: $model->model, timeout: (int) config('chat.request_timeout'),
            );

            foreach ($stream as $event) {
                if ($isStopped()) {
                    return null;
                }

                $text .= $event instanceof TextDelta ? $event->delta : '';

                // nginx memutus aliran yang diam selama 60 detik.
                yield ['type' => 'progress'];
            }
        } finally {
            $answer?->usage()->saveTo($model);
            $answer?->stop();
        }

        return trim($text) === '' ? throw new RuntimeException('Model tidak menulis ringkasan apa pun.') : trim($text);
    }

    /**
     * Bagi percakapannya supaya setiap bagian muat, tanpa memotong satu pesan di tengah.
     *
     * @param  Collection<int, ConversationMessage>  $rows
     * @return list<string>
     */
    private function parts(Collection $rows, bool $isLocal, PromptSize $size, ?int $window): array
    {
        $room = (int) min(config('chat.context.part_tokens'), ($window ?? self::CAUTIOUS_WINDOW) * config('chat.context.part_share')) / $size->rate->perCharacter;
        $parts = [''];

        foreach (ProgramPrompt::transcript($this->readable($rows, $isLocal)) as $entry) {
            $entry = mb_strlen($entry) > config('chat.context.message_characters')
                ? mb_substr($entry, 0, config('chat.context.message_characters')).' [dipotong]'
                : $entry;
            $last = array_key_last($parts);

            if ($parts[$last] !== '' && mb_strlen($parts[$last]) + mb_strlen($entry) > $room) {
                $parts[] = $entry;
            } else {
                $parts[$last] = ltrim("{$parts[$last]}\n\n{$entry}");
            }
        }

        return $parts;
    }

    /**
     * Pesannya seperti yang boleh dibaca model ini, dengan isi dokumen dan nama gambarnya.
     *
     * @param  Collection<int, ConversationMessage>  $rows
     * @return list<Message>
     */
    private function readable(Collection $rows, bool $isLocal): array
    {
        return (new PrepareMessagesForModel(supportsImages: false))->prepare($this->history->compose($rows, $isLocal, [...ConversationHistory::PROPOSAL_TOOLS, ...ServerTool::query()->pluck('alias')]));
    }
}
