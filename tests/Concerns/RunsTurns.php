<?php

namespace Tests\Concerns;

use App\Chat\PendingTurn;
use App\Chat\TurnRecorder;
use App\Models\ProviderModel;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

trait RunsTurns
{
    /**
     * @return list<array<string, mixed>>
     */
    protected function events(TestResponse $response): array
    {
        $response->assertOk();

        return collect(explode("\n\n", trim($response->streamedContent())))
            ->map(fn (string $block): array => json_decode(substr($block, strlen('data: ')), true, flags: JSON_THROW_ON_ERROR))
            ->all();
    }

    /**
     * @param  list<Upload>  $uploads
     */
    protected function pendingTurn(string $text = 'Halo', ?ProviderModel $model = null, ?string $conversationId = null, array $uploads = []): PendingTurn
    {
        $user = User::query()->first() ?? User::factory()->create();

        return new PendingTurn(
            $user,
            $conversationId ?? app(TurnRecorder::class)->openConversation($user, $text),
            $text,
            collect($uploads),
            $model ?? ProviderModel::factory()->create(),
        );
    }

    /**
     * Tirukan server OpenAI-compatible yang mengirim jawaban sepotong demi sepotong.
     *
     * @param  list<string>  $parts
     * @param  list<string>  $thoughts
     */
    protected function fakeOpenAiCompatible(array $parts = ['Halo', ' juga'], array $thoughts = []): void
    {
        $deltas = [
            ...array_map(fn (string $thought): array => ['reasoning_content' => $thought], $thoughts),
            ...array_map(fn (string $part): array => ['content' => $part], $parts),
        ];

        $chunks = array_map(fn (array $delta): string => 'data: '.json_encode([
            'id' => 'chatcmpl-1', 'object' => 'chat.completion.chunk', 'model' => 'model-lokal',
            'choices' => [['index' => 0, 'delta' => $delta, 'finish_reason' => null]],
        ]), $deltas);

        $chunks[] = 'data: '.json_encode([
            'id' => 'chatcmpl-1', 'object' => 'chat.completion.chunk', 'model' => 'model-lokal',
            'choices' => [['index' => 0, 'delta' => (object) [], 'finish_reason' => 'stop']],
        ]);
        $chunks[] = 'data: [DONE]';

        // Dibuat lewat closure karena isi jawaban tiruan hanya bisa dibaca sekali.
        Http::fake(['localhost:1234/*' => fn () => Http::response(implode("\n\n", $chunks)."\n\n", 200, ['Content-Type' => 'text/event-stream'])]);
    }
}
