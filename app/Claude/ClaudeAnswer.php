<?php

namespace App\Claude;

use App\Ai\PrepareMessagesForModel;
use Generator;
use Illuminate\Support\Str;
use IteratorAggregate;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\Streaming\Events;
use Laravel\Ai\Streaming\Events\StreamEvent;

/**
 * Satu jawaban dari Claude Code. Kejadiannya sama dengan aliran dari SDK, dan prosesnya selalu diakhiri
 * saat jawabannya selesai, dijeda, gagal, atau tidak dibaca lagi.
 *
 * @implements IteratorAggregate<int, StreamEvent|Waiting>
 */
class ClaudeAnswer implements IteratorAggregate
{
    /** Kesempatan untuk menjawab setelah alatnya habis. Setelah itu Claude Code berhenti sendiri. */
    private const SPARE_STEPS = 2;

    /** @var list<array<string, mixed>> */
    private array $steps = [];

    private bool $isPaused = false;

    private ?string $errorCategory = null;

    private ?int $resetsAt = null;

    /**
     * @param  list<array<string, mixed>>  $content  isi pesan dari ClaudePrompt
     * @param  int  $maxSteps  langkah terakhir hanya untuk menjawab, seperti di SDK
     */
    public function __construct(
        private readonly ClaudeProgram $program,
        private readonly string $instructions,
        private readonly string $model,
        private readonly array $content,
        private readonly ClaudeTools $tools = new ClaudeTools([]),
        private readonly int $maxSteps = 1,
        private readonly ?int $quietSeconds = null,
    ) {}

    /**
     * @return Generator<int, StreamEvent|Waiting>
     */
    public function getIterator(): Generator
    {
        $process = $this->program->open($this->instructions, $this->model, ! $this->tools->isEmpty(), $this->maxSteps + self::SPARE_STEPS);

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

                if ($this->isPaused) {
                    return;
                }
            }

            throw ClaudeFailed::stopped('Proses berakhir tanpa hasil. '.$process->errorOutput());
        } finally {
            $process->stop();
        }
    }

    /** Benar kalau ada usulan yang menunggu keputusan pengguna. */
    public function isPaused(): bool
    {
        return $this->isPaused;
    }

    /**
     * Langkah jawaban ini, dalam bentuk yang disimpan SDK.
     *
     * @return list<array<string, mixed>>
     */
    public function steps(): array
    {
        return array_values(array_filter($this->steps, fn (array $step): bool => $step['content'] !== '' || $step['tool_calls'] !== []));
    }

    /**
     * @param  array<string, mixed>  $message
     * @return Generator<int, StreamEvent>
     */
    private function read(array $message): Generator
    {
        // Dikirim sebelum model diminta menjawab, jadi alat yang tidak dikenal belum sempat berjalan.
        if ($message['type'] === 'system' && ($message['subtype'] ?? null) === 'init' && ! $this->tools->match($message['tools'] ?? [])) {
            throw ClaudeFailed::unexpectedTools($message['tools'] ?? []);
        }

        if ($message['type'] === 'assistant') {
            $this->errorCategory = $message['error'] ?? $this->errorCategory;
        } elseif ($message['type'] === 'rate_limit_event' && ($message['rate_limit_info']['status'] ?? null) === 'rejected') {
            $this->resetsAt = $message['rate_limit_info']['resetsAt'] ?? null;
        } elseif ($message['type'] === 'stream_event') {
            yield from $this->stream($message['event']);
        }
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
            $this->steps[] = ['content' => '', 'tool_calls' => [], 'reasoning' => '', 'replay_blocks' => [], 'provider_tool_calls' => []];
        } elseif (($block['type'] ?? null) === 'tool_use') {
            yield new Events\ToolInputStart($id, $block['id'], $this->shortName($block['name']), time());
        } elseif (($delta['type'] ?? null) === 'text_delta') {
            $this->steps[array_key_last($this->steps)]['content'] .= $delta['text'];

            yield new Events\TextDelta($id, $id, $delta['text'], time());
        } elseif (($delta['type'] ?? null) === 'input_json_delta') {
            yield new Events\ToolInputDelta($id, $id, $delta['partial_json'] ?? '', time());
        } elseif (($delta['type'] ?? null) === 'thinking_delta') {
            yield new Events\ReasoningDelta($id, $id, $delta['thinking'] ?? '', time());
        }
    }

    /**
     * Layani server alat. Alatnya berjalan di proses ini, karena batas dan catatan satu giliran ada di sini.
     *
     * @param  array<string, mixed>  $request
     * @return Generator<int, StreamEvent>
     */
    private function serve(ClaudeProcess $process, array $request): Generator
    {
        $message = $request['request']['message'] ?? [];

        if (($message['method'] ?? null) !== 'tools/call') {
            $process->reply($request, $this->tools->answer($message));

            return;
        }

        $call = new ToolCall(
            (string) ($message['params']['_meta']['claudecode/toolUseId'] ?? Str::uuid()),
            $this->shortName((string) $message['params']['name']),
            $message['params']['arguments'] ?? [],
        );

        yield new Events\ToolCall($call->id, $call, time());

        $result = count($this->steps) >= $this->maxSteps ? PrepareMessagesForModel::TOOLS_USED_UP : $this->tools->call($call->name, $call->arguments, $call->id);

        $this->steps[array_key_last($this->steps)]['tool_calls'][] = [
            'id' => $call->id, 'name' => $call->name, 'arguments' => $call->arguments, 'result_id' => null,
            ...$result === null ? ['approval_reason' => null] : ['result' => $result],
        ];

        if ($result === null) {
            $this->isPaused = true;

            return;
        }

        yield new Events\ToolResult($call->id, new ToolResult($call->id, $call->name, $call->arguments, $result), true, null, time());

        $process->reply($request, ['content' => [['type' => 'text', 'text' => $result]]]);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function finish(array $result): void
    {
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
