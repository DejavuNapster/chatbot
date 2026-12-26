<?php

namespace Tests\Concerns;

use App\Ai\Effort;
use App\Ai\ProviderDriver;
use App\Chat\PendingTurn;
use App\Chat\TurnRecorder;
use App\Models\Provider;
use App\Models\ProviderModel;
use App\Models\Upload;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Ai\Models\ConversationMessage;

trait RunsTurns
{
    /** @var array<string, list<mixed>> langkah tiruan yang belum dipakai, menurut alamat server */
    private array $steps = [];

    /** Token pertanyaan yang dilaporkan server tiruan, atau kosong kalau servernya tidak melaporkan. */
    protected ?int $reportedTokens = null;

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
     * @param  array<string, mixed>  $extra
     * @return list<array<string, mixed>>
     */
    protected function send(string $text, array $extra = [], ?ProviderModel $model = null): array
    {
        $model ??= ProviderModel::query()->first() ?? ProviderModel::factory()->create();

        return $this->events($this->postJson('/turns', ['model_id' => $model->id, 'text' => $text, ...$extra]));
    }

    protected function onlineModel(): ProviderModel
    {
        $provider = Provider::factory()->cloud(ProviderDriver::OpenAiCompatible)->create(['url' => 'https://openrouter.ai/api/v1']);

        return ProviderModel::factory()->for($provider)->create();
    }

    /**
     * @return Collection<int, Request>
     */
    protected function sent(): Collection
    {
        return Http::recorded()->map(fn (array $pair): Request => $pair[0]);
    }

    /**
     * @return list<string>
     */
    protected function sentInstructions(): array
    {
        return $this->sent()->map(fn (Request $request): string => $request['messages'][0]['content'])->all();
    }

    /**
     * Balasan alat yang diterima model di permintaan terakhir.
     *
     * @return list<string>
     */
    protected function toolReplies(): array
    {
        return collect($this->sent()->last()['messages'])->where('role', 'tool')->pluck('content')->values()->all();
    }

    /**
     * @param  list<Upload>  $uploads
     */
    protected function pendingTurn(string $text = 'Halo', ?ProviderModel $model = null, ?string $conversationId = null, array $uploads = [], ?ConversationMessage $resumes = null, ?Effort $effort = null): PendingTurn
    {
        $user = User::query()->first() ?? User::factory()->create();

        return new PendingTurn(
            $user,
            $conversationId ?? app(TurnRecorder::class)->openConversation($user, $text),
            $text,
            collect($uploads),
            $model ?? ProviderModel::factory()->create(),
            $resumes,
            $effort,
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

        // Dibuat lewat closure karena isi jawaban tiruan hanya bisa dibaca sekali.
        Http::fake(['localhost:1234/*' => fn () => $this->streamed($deltas, 'stop')]);
    }

    /**
     * Tirukan model yang memakai alat. Setiap unsur adalah satu langkah: teks jawaban, atau daftar yang berisi
     * panggilan alat dan boleh diawali teks. Kalau langkahnya habis, server menjawab dengan kesalahan.
     *
     * @param  list<string|list<string|array{string, array<string, mixed>}>>  $steps
     */
    protected function fakeSteps(array $steps, string $url = 'localhost:1234/*'): void
    {
        $isNew = ! isset($this->steps[$url]);
        $this->steps[$url] = [...$this->steps[$url] ?? [], ...$steps];

        if ($isNew) {
            Http::fake([$url => fn () => $this->nextStep($url)]);
        }
    }

    private function nextStep(string $url): PromiseInterface
    {
        $step = array_shift($this->steps[$url]);

        if ($step === null) {
            return Http::response('', 500);
        }

        $deltas = array_map(fn (string $text): array => ['content' => $text], array_values(array_filter((array) $step, is_string(...))));
        $calls = is_array($step) ? array_values(array_filter($step, is_array(...))) : [];

        foreach ($calls as $index => [$name, $arguments]) {
            $deltas[] = ['tool_calls' => [[
                'index' => $index, 'id' => (string) Str::uuid(), 'type' => 'function',
                'function' => ['name' => $name, 'arguments' => json_encode($arguments)],
            ]]];
        }

        return $this->streamed($deltas, $calls === [] ? 'stop' : 'tool_calls');
    }

    /**
     * @param  list<array<string, mixed>>  $deltas
     */
    protected function streamed(array $deltas, string $finishReason): PromiseInterface
    {
        $chunk = fn (array|object $delta, ?string $finish = null): string => 'data: '.json_encode([
            'id' => 'chatcmpl-1', 'object' => 'chat.completion.chunk', 'model' => 'model-lokal',
            'choices' => [['index' => 0, 'delta' => $delta, 'finish_reason' => $finish]],
        ]);

        // Seperti server aslinya, laporannya datang sendiri setelah jawabannya selesai.
        $usage = $this->reportedTokens === null ? [] : ['data: '.json_encode([
            'id' => 'chatcmpl-1', 'object' => 'chat.completion.chunk', 'model' => 'model-lokal', 'choices' => [],
            'usage' => ['prompt_tokens' => $this->reportedTokens, 'completion_tokens' => 5, 'total_tokens' => $this->reportedTokens + 5],
        ])];

        return Http::response(
            implode("\n\n", [...array_map($chunk, $deltas), $chunk((object) [], $finishReason), ...$usage, 'data: [DONE]'])."\n\n",
            200,
            ['Content-Type' => 'text/event-stream'],
        );
    }
}
