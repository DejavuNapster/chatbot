<?php

namespace App\Programs;

use App\Ai\PrepareMessagesForModel;
use Generator;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\Streaming\Events;
use Laravel\Ai\Streaming\Events\StreamEvent;

/**
 * Langkah satu jawaban, dan alat yang berjalan di dalamnya. Alatnya berjalan di proses ini, karena batas dan catatan satu giliran ada di sini.
 */
class AnswerSteps
{
    /** @var list<array<string, mixed>> */
    private array $steps = [];

    private bool $isPaused = false;

    public function __construct(private readonly ProgramTools $tools, private readonly int $maxSteps) {}

    public function begin(): void
    {
        $this->steps[] = ['content' => '', 'tool_calls' => [], 'reasoning' => '', 'replay_blocks' => [], 'provider_tool_calls' => []];
    }

    public function write(string $text): void
    {
        $this->steps[array_key_last($this->steps)]['content'] .= $text;
    }

    public function count(): int
    {
        return count($this->steps);
    }

    /** Benar kalau langkah terakhir sudah memakai alat. */
    public function usedTools(): bool
    {
        return $this->steps !== [] && $this->steps[array_key_last($this->steps)]['tool_calls'] !== [];
    }

    /**
     * Jalankan satu alat dan kembalikan hasilnya, atau kosong kalau usulannya menunggu pengguna.
     *
     * @return Generator<int, StreamEvent, mixed, ?string>
     */
    public function call(ToolCall $call): Generator
    {
        yield new Events\ToolCall($call->id, $call, time());

        $result = $this->count() >= $this->maxSteps ? PrepareMessagesForModel::TOOLS_USED_UP : $this->tools->call($call->name, $call->arguments, $call->id);

        $this->steps[array_key_last($this->steps)]['tool_calls'][] = [
            'id' => $call->id, 'name' => $call->name, 'arguments' => $call->arguments, 'result_id' => null,
            ...$result === null ? ['approval_reason' => null] : ['result' => $result],
        ];

        if ($result === null) {
            $this->isPaused = true;
        } else {
            yield new Events\ToolResult($call->id, new ToolResult($call->id, $call->name, $call->arguments, $result), true, null, time());
        }

        return $result;
    }

    public function isPaused(): bool
    {
        return $this->isPaused;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return array_values(array_filter($this->steps, fn (array $step): bool => $step['content'] !== '' || $step['tool_calls'] !== []));
    }
}
