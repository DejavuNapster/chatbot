<?php

namespace App\Antigravity;

use App\Programs\AnswerSteps;
use App\Programs\ProgramAnswer;
use App\Programs\ProgramPrompt;
use App\Programs\ProgramTools;
use App\Programs\ProgramUsage;
use App\Programs\Waiting;
use Generator;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Streaming\Events;
use Laravel\Ai\Streaming\Events\StreamEvent;

/**
 * Satu jawaban dari Antigravity.
 */
class AntigravityAnswer implements ProgramAnswer
{
    /** Kesempatan untuk menjawab setelah alatnya habis. */
    private const SPARE_STEPS = 2;

    /** Pesan yang diawali garis miring dianggap perintah oleh Antigravity, misalnya /compact. Jadi isinya selalu diberi pembuka. */
    private const OPENING = '(Catatan aplikasi: Balas pesan pengguna di bawah ini.)';

    private readonly AnswerSteps $steps;

    private ?AntigravityProcess $process = null;

    /** @var array<string, true> alat yang sudah dijalankan aplikasi ini, jadi boleh diizinkan */
    private array $served = [];

    /** @var array<string, true> alat yang hasilnya belum diterima Antigravity */
    private array $running = [];

    /** @var ?array{mime: string, data: string} gambar yang belum sampai ke modelnya */
    private ?array $picture = null;

    private bool $startsNewStep = true;

    private bool $isFinished = false;

    private ?int $inputTokens = null;

    private ?int $contextWindow = null;

    /**
     * @param  list<array<string, string>>  $content
     */
    public function __construct(
        private readonly AntigravityProgram $program,
        private readonly string $instructions,
        private readonly string $model,
        private readonly array $content,
        private readonly ProgramTools $tools,
        private readonly int $maxSteps,
        private readonly ?int $quietSeconds,
    ) {
        $this->steps = new AnswerSteps($tools, $maxSteps);
    }

    /**
     * @return Generator<int, StreamEvent|Waiting>
     */
    public function getIterator(): Generator
    {
        try {
            yield from $this->program->ensureIsolated();
            yield from $this->run();
        } catch (AntigravityFailed $exception) {
            // Bentuk kesalahan saat kuota habis tidak didokumentasikan, jadi sisa kuotanya ditanyakan langsung.
            $limit = $exception->error->needsSettings ? null : $this->program->usage()[0] ?? null;

            throw $limit !== null && $limit['remaining'] <= 0 ? AntigravityFailed::quotaUsedUp($limit['resets_at'], $exception->getMessage()) : $exception;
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
        return new ProgramUsage($this->inputTokens, $this->contextWindow);
    }

    public function stop(): void
    {
        $this->process?->stop();
        $this->process = null;
    }

    /**
     * @return Generator<int, StreamEvent|Waiting>
     */
    private function run(): Generator
    {
        $process = $this->process = $this->program->open($this->instructions, $this->tools);

        try {
            $process->initialize();

            foreach ($process->messages($this->quietSeconds ?? (int) config('chat.request_timeout')) as $message) {
                $method = $message['method'] ?? null;

                if ($message === null) {
                    yield new Waiting;
                } elseif ($answered = $process->answered($message)) {
                    $this->advance($process, ...$answered);
                } elseif ($method === 'session/update') {
                    yield from $this->read($process, $message['params']['update'] ?? []);
                } elseif ($method === 'session/request_permission') {
                    $process->decide($message, isset($this->served[$message['params']['toolCall']['toolCallId'] ?? '']));
                } elseif (isset($message['method'], $message['id'])) {
                    $process->refuse($message);
                }

                if ($this->isFinished || $this->isPaused()) {
                    return;
                }
            }

            throw AntigravityFailed::stopped('Proses berakhir tanpa hasil. '.$process->errorOutput());
        } finally {
            $this->stop();
        }
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function advance(AntigravityProcess $process, string $method, array $result): void
    {
        if ($method === 'session/new') {
            if (! in_array($this->model, array_column($result['models']['availableModels'] ?? [], 'modelId'), true)) {
                throw AntigravityFailed::modelMissing($this->model, 'Model tidak ada di daftar akunnya.');
            }

            $process->request('session/set_model', ['modelId' => $this->model]);
        } elseif ($method === 'session/set_model') {
            $this->ask($process, $this->content);
        } elseif ($method === 'session/prompt' && $this->picture !== null && ($result['stopReason'] ?? null) === 'cancelled') {
            $this->ask($process, ProgramPrompt::picture($this->picture));
            $this->picture = null;
        } elseif ($method === 'session/prompt') {
            $this->finish((string) ($result['stopReason'] ?? ''));
        }
    }

    /**
     * @param  list<array<string, string>>  $content
     */
    private function ask(AntigravityProcess $process, array $content): void
    {
        $process->request('session/prompt', ['prompt' => [['type' => 'text', 'text' => self::OPENING], ...array_map(fn (array $part): array => $part['type'] === 'image'
            ? ['type' => 'image', 'mimeType' => $part['mime'], 'data' => $part['data']]
            : $part, $content)]]);
    }

    /**
     * @param  array<string, mixed>  $update
     * @return Generator<int, StreamEvent>
     */
    private function read(AntigravityProcess $process, array $update): Generator
    {
        $id = (string) Str::uuid();
        $kind = $update['sessionUpdate'] ?? null;
        $text = (string) ($update['content']['text'] ?? '');

        if ($kind === 'agent_message_chunk') {
            $this->beginStep($this->steps->usedTools());
            $this->steps->write($text);

            yield new Events\TextDelta($id, $id, $text, time());
        } elseif ($kind === 'agent_thought_chunk') {
            yield new Events\ReasoningDelta($id, $id, $text, time());
        } elseif ($kind === 'tool_call') {
            yield from $this->serve($process, $update);
        } elseif ($kind === 'tool_call_update' && in_array($update['status'] ?? null, ['completed', 'failed'], true)) {
            unset($this->running[$update['toolCallId'] ?? '']);

            // Gambar di hasil alat hanya disimpan Antigravity sebagai berkas. Modelnya baru melihatnya kalau dikirim sebagai pesan.
            if ($this->picture !== null && $this->running === []) {
                $process->interrupt();
            }
        } elseif ($kind === 'usage_update') {
            // Dikirim setiap kali model selesai menulis. Alat yang dipanggil bersamaan datang setelahnya, dan termasuk langkah yang sama.
            $this->startsNewStep = $this->startsNewStep || $this->steps->usedTools();
            $this->inputTokens ??= $update['_meta']['antigravity']['turnUsage']['inputTokens'] ?? null;
            $this->contextWindow = $update['size'] ?? $this->contextWindow;
        }
    }

    /**
     * Alat dijalankan begitu dipanggil, sebelum Antigravity meminta izin. Jadi tidak ada izin untuk alat yang belum dijalankan aplikasi ini.
     *
     * @param  array<string, mixed>  $update
     * @return Generator<int, StreamEvent>
     */
    private function serve(AntigravityProcess $process, array $update): Generator
    {
        $id = (string) ($update['toolCallId'] ?? '');
        $fullName = (string) ($update['name'] ?? '');
        $definition = array_find($this->tools->definitions(), fn (array $tool): bool => AntigravityProgram::TOOL_PREFIX.$tool['name'] === $fullName);

        if ($definition === null) {
            throw AntigravityFailed::unexpectedTool($fullName);
        }

        $this->beginStep(false);

        if ($this->steps->count() > $this->maxSteps + self::SPARE_STEPS) {
            throw AntigravityFailed::stopped('Terus memanggil alat setelah batasnya habis.');
        }

        // Antigravity menambahkan keterangannya sendiri ke isian alat.
        $arguments = array_intersect_key($update['rawInput'] ?? [], (array) $definition['inputSchema']['properties']);
        $result = yield from $this->steps->call(new ToolCall($id, $definition['name'], $arguments));

        if ($result !== null) {
            $this->served[$id] = true;
            $process->deliver(count($this->served), $definition['name'], $result);
            $this->running[$id] = true;
            $this->picture = $this->tools->picture() ?? $this->picture;
        }
    }

    private function beginStep(bool $isNeeded): void
    {
        if ($this->startsNewStep || $isNeeded) {
            $this->steps->begin();
            $this->startsNewStep = false;
        }
    }

    private function finish(string $reason): void
    {
        if ($reason !== 'end_turn' || $this->steps() === []) {
            throw AntigravityFailed::stopped("Berakhir dengan alasan {$reason}, ".count($this->steps()).' langkah.');
        }

        $this->isFinished = true;
    }
}
