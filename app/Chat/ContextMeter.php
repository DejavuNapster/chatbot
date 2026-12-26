<?php

namespace App\Chat;

use App\Ai\ChatAgent;
use App\Ai\LmStudio;
use App\Ai\ProviderDriver;
use App\Models\ProviderModel;
use App\Programs\ProgramTools;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Responses\Data\ToolResult;

/**
 * Memperkirakan berapa banyak konteks yang akan terpakai. Setiap model menghitung token dengan caranya sendiri,
 * jadi perkiraannya disesuaikan dengan laporan dari jawaban-jawaban terakhir model itu.
 */
class ContextMeter
{
    private const REPORTS = 20;

    public function __construct(private readonly LmStudio $lmStudio) {}

    public function measure(PendingTurn $turn, TurnContext $context): PromptSize
    {
        $agent = (new ChatAgent($turn->model, $context))->continue($turn->conversationId, as: $turn->user);
        $messages = $agent->preparedMessages(new UserMessage($turn->text, $turn->attachments()));

        return new PromptSize(
            mb_strlen($agent->instructions())
                + mb_strlen((string) json_encode((new ProgramTools($agent->tools()))->definitions(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
                + self::characters($messages),
            array_sum(array_map(fn (Message $message): int => $message instanceof UserMessage ? $message->attachments->count() : 0, $messages)),
            $this->rate($turn->model, $turn->conversationId),
        );
    }

    /**
     * @param  list<Message>  $messages
     */
    public static function characters(array $messages): int
    {
        return array_sum(array_map(fn (Message $message): int => mb_strlen((string) $message->content) + match (true) {
            $message instanceof AssistantMessage => mb_strlen((string) json_encode($message->toolCalls, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            $message instanceof ToolResultMessage => $message->toolResults->sum(fn (ToolResult $result): int => mb_strlen($result->text())),
            default => 0,
        }, $messages));
    }

    /** Ukuran konteks model, atau kosong kalau tidak diketahui. */
    public function window(ProviderModel $model): ?int
    {
        // Pengguna bisa memuat ulang modelnya dengan ukuran lain kapan saja.
        $loaded = $this->lmStudio->models($model->provider)[$model->model]['context_window'] ?? null;

        if ($loaded !== null && $loaded !== $model->context_window) {
            $model->update(['context_window' => $loaded]);
        }

        return $model->context_window ?? match ($model->provider->driver) {
            ProviderDriver::ClaudeSubscription => 200_000,
            ProviderDriver::GeminiSubscription => 1_000_000,
            default => null,
        };
    }

    /** Jumlah token yang membuat percakapannya diringkas. */
    public function limit(?int $window): int
    {
        return (int) min(config('chat.context.compact_tokens'), ($window ?? INF) * config('chat.context.compact_share'));
    }

    /**
     * Catat ukuran sebenarnya di jawaban yang baru disimpan. Gambar dihitung berbeda, jadi permintaan yang memuatnya dilewati.
     */
    public function learn(PendingTurn $turn, PromptSize $size, ?int $tokens): void
    {
        $answer = $tokens > 0 && $size->images === 0
            ? ConversationMessage::query()->where('conversation_id', $turn->conversationId)->where('role', 'assistant')->orderByDesc('id')->first()
            : null;

        $answer?->update(['meta' => [...$answer->meta, 'prompt' => ['characters' => $size->characters, 'tokens' => $tokens]]]);
    }

    /** Laporan dari percakapan ini lebih tepat, jadi diletakkan paling depan. */
    private function rate(ProviderModel $model, string $conversationId): TokenRate
    {
        $reports = ConversationMessage::query()
            ->where('role', 'assistant')
            ->where('meta->provider', $model->provider->sdkName())
            ->where('meta->model', $model->model)
            ->whereNotNull('meta->prompt')
            ->orderByRaw('conversation_id = ? desc', [$conversationId])
            ->orderByDesc('id')->limit(self::REPORTS)->get();

        return TokenRate::from($reports->map(fn (ConversationMessage $answer): array => $answer->meta['prompt']), match ($model->provider->driver) {
            // Hasil pengukuran untuk bahasa Indonesia. Bahasa Inggris memakai lebih sedikit.
            ProviderDriver::ClaudeSubscription, ProviderDriver::Anthropic => 0.55,
            default => 1 / 3,
        });
    }
}
