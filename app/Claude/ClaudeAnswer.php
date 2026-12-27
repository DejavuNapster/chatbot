<?php

namespace App\Claude;

use App\Ai\Effort;
use App\Programs\AnswerSteps;
use App\Programs\ProgramAnswer;
use App\Programs\ProgramTools;
use App\Programs\ProgramUsage;
use App\Programs\Waiting;
use Generator;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Streaming\Events;
use Laravel\Ai\Streaming\Events\StreamEvent;

/**
 * Satu jawaban dari Claude Code.
 */
class ClaudeAnswer implements ProgramAnswer
{
    /** Kesempatan untuk menjawab setelah alatnya habis. Setelah itu Claude Code berhenti sendiri. */
    private const SPARE_STEPS = 2;

    private readonly AnswerSteps $steps;

    private ?ClaudeProcess $process = null;

    private ?string $errorCategory = null;

    private ?int $resetsAt = null;

    private ?int $inputTokens = null;

    private ?int $contextWindow = null;

    /** @var list<array{period: string, remaining: float, resets_at: int}>|null */
    private ?array $quota = null;

    /**
     * @param  list<array<string, string>>  $content
     */
    public function __construct(
        private readonly ClaudeProgram $program,
        private readonly string $instructions,
        private readonly string $model,
        private readonly array $content,
        private readonly ProgramTools $tools,
        private readonly int $maxSteps,
        private readonly ?int $quietSeconds,
        private readonly ?Effort $effort = null,
    ) {
        $this->steps = new AnswerSteps($tools, $maxSteps);
    }

    /**
     * @return Generator<int, StreamEvent|Waiting>
     */
    public function getIterator(): Generator
    {
        $process = $this->process = $this->program->open($this->instructions, $this->model, ! $this->tools->isEmpty(), $this->maxSteps + self::SPARE_STEPS, effort: $this->effort);

        try {
            $process->initialize();

            foreach ($process->messages($this->quietSeconds ?? (int) config('chat.request_timeout')) as $message) {
                if ($message === null) {
                    yield new Waiting;
                } elseif (ClaudeProcess::opening($message)) {
                    $process->ask($this->content);
                } elseif ($message['type'] === 'control_request') {
                    yield from $this->serve($process, $message);
                } elseif ($message['type'] === 'result') {
                    $this->finish($message);

                    return;
                } else {
                    yield from $this->read($message);
                }

                if ($this->isPaused()) {
                    return;
                }
            }

            throw ClaudeFailed::stopped('Proses berakhir tanpa hasil. '.$process->errorOutput());
        } finally {
            $this->stop();
        }
    }

    public function isPaused(): bool
    {
        return $this->steps->isPaused();
    }

    public function steps(): array
    {
        return $this->steps->all();
    }

    public function usage(): ProgramUsage
    {
        return new ProgramUsage($this->inputTokens, $this->contextWindow, $this->quota);
    }

    public function stop(): void
    {
        $this->process?->stop();
        $this->process = null;
    }

    /**
     * @param  array<string, mixed>  $message
     * @return Generator<int, StreamEvent>
     */
    private function read(array $message): Generator
    {
        // Dikirim sebelum model diminta menjawab, jadi alat yang tidak dikenal belum sempat berjalan.
        if ($message['type'] === 'system' && ($message['subtype'] ?? null) === 'init' && ! $this->hasOnlyOurTools($message['tools'] ?? [])) {
            throw ClaudeFailed::unexpectedTools($message['tools'] ?? []);
        }

        if ($message['type'] === 'assistant') {
            $this->errorCategory = $message['error'] ?? $this->errorCategory;
        } elseif ($message['type'] === 'rate_limit_event') {
            $this->noteLimits($message['rate_limit_info'] ?? []);
        } elseif ($message['type'] === 'stream_event') {
            yield from $this->stream($message['event']);
        }
    }

    /**
     * @param  array<string, mixed>  $limits
     */
    private function noteLimits(array $limits): void
    {
        if (($limits['status'] ?? null) === 'rejected') {
            $this->resetsAt = $limits['resetsAt'] ?? null;
        }

        $this->quota = collect($limits['unifiedWindows'] ?? [])
            ->filter(fn (mixed $window): bool => isset($window['utilization'], $window['resetsAt']))
            ->map(fn (array $window, string $period): array => [
                'period' => $period, 'remaining' => max(0.0, 1 - $window['utilization']), 'resets_at' => $window['resetsAt'],
            ])
            ->values()->all() ?: $this->quota;
    }

    /**
     * @param  array<string, mixed>  $event
     * @return Generator<int, StreamEvent>
     */
    private function stream(array $event): Generator
    {
        $id = (string) Str::uuid();
        $block = $event['content_block'] ?? [];
        $delta = $event['delta'] ?? [];

        if ($event['type'] === 'message_start') {
            $this->steps->begin();
            $usage = $event['message']['usage'] ?? [];
            // Token yang tersimpan sementara di server Anthropic dilaporkan terpisah.
            $this->inputTokens ??= array_sum(array_intersect_key($usage, array_flip(['input_tokens', 'cache_creation_input_tokens', 'cache_read_input_tokens']))) ?: null;
        } elseif (($block['type'] ?? null) === 'tool_use') {
            yield new Events\ToolInputStart($id, $block['id'], $this->shortName($block['name']), time());
        } elseif (($delta['type'] ?? null) === 'text_delta') {
            $this->steps->write($delta['text']);

            yield new Events\TextDelta($id, $id, $delta['text'], time());
        } elseif (($delta['type'] ?? null) === 'input_json_delta') {
            yield new Events\ToolInputDelta($id, $id, $delta['partial_json'] ?? '', time());
        } elseif (($delta['type'] ?? null) === 'thinking_delta') {
            yield new Events\ReasoningDelta($id, $id, $delta['thinking'] ?? '', time());
        }
    }

    /**
     * Layani server alat.
     *
     * @param  array<string, mixed>  $request
     * @return Generator<int, StreamEvent>
     */
    private function serve(ClaudeProcess $process, array $request): Generator
    {
        $message = $request['request']['message'] ?? [];

        if (($message['method'] ?? null) !== 'tools/call') {
            $process->reply($request, $this->describe($message));

            return;
        }

        $call = new ToolCall(
            (string) ($message['params']['_meta']['claudecode/toolUseId'] ?? Str::uuid()),
            $this->shortName((string) $message['params']['name']),
            $message['params']['arguments'] ?? [],
        );

        $result = yield from $this->steps->call($call);

        if ($result !== null) {
            $picture = $this->tools->picture();

            $process->reply($request, ['content' => [
                ['type' => 'text', 'text' => $result],
                ...$picture === null ? [] : [['type' => 'image', 'data' => $picture['data'], 'mimeType' => $picture['mime']]],
            ]]);
        }
    }

    /**
     * Balasan untuk permintaan selain pemanggilan alat.
     *
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>|object
     */
    private function describe(array $message): array|object
    {
        return match ($message['method'] ?? null) {
            'initialize' => [
                'protocolVersion' => $message['params']['protocolVersion'] ?? '2025-06-18',
                'capabilities' => ['tools' => (object) []],
                'serverInfo' => ['name' => ClaudeProgram::TOOL_SERVER, 'version' => '1.0.0'],
            ],
            'tools/list' => ['tools' => $this->tools->definitions()],
            default => (object) [],
        };
    }

    /**
     * Benar kalau semua alat aplikasi ini tersambung, dan tidak ada alat lain.
     *
     * @param  list<string>  $reported
     */
    private function hasOnlyOurTools(array $reported): bool
    {
        $offered = array_map(fn (string $name): string => ClaudeProgram::TOOL_PREFIX.$name, $this->tools->names());
        sort($offered);
        sort($reported);

        return $offered === $reported;
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function finish(array $result): void
    {
        $this->contextWindow = $result['modelUsage'][$this->model]['contextWindow'] ?? null;

        if (! ($result['is_error'] ?? false)) {
            return;
        }

        $detail = is_string($result['result'] ?? null) ? $result['result'] : implode(' ', $result['errors'] ?? [(string) ($result['subtype'] ?? '')]);

        throw ClaudeFailed::reported($this->errorCategory, $detail, $this->model, $this->resetsAt);
    }

    private function shortName(string $tool): string
    {
        return Str::after($tool, ClaudeProgram::TOOL_PREFIX);
    }
}
