<?php

namespace App\Chat;

use App\Ai\ChatAgent;
use App\Ai\ErrorTranslator;
use App\Ai\ProviderRegistry;
use App\Memory\TurnMemory;
use Generator;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolResult;
use Throwable;

class SendMessage
{
    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly TurnRegistry $turns,
        private readonly TurnRecorder $recorder,
        private readonly ErrorTranslator $errors,
    ) {}

    /**
     * Jalankan satu giliran obrolan dan kirim kejadiannya satu per satu.
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function handle(PendingTurn $turn): Generator
    {
        $turnId = $this->turns->start($turn);
        $provider = $turn->model->provider;
        $memory = TurnMemory::for($turn);
        $lastMessageId = $this->recorder->lastMessageId($turn->conversationId);
        $partial = '';
        $startsNewPart = false;

        try {
            yield ['type' => 'started', 'turn_id' => $turnId, 'conversation_id' => $turn->conversationId];

            $stream = (new ChatAgent($turn->model, $memory))
                ->continue($turn->conversationId, as: $turn->user)
                ->stream(
                    $turn->text,
                    $turn->attachments(),
                    provider: $this->registry->register($provider),
                    model: $turn->model->model,
                    timeout: (int) config('chat.request_timeout'),
                );

            foreach ($stream as $event) {
                if ($this->turns->stopRequested($turnId)) {
                    $this->recorder->recordStopped($turn, $partial, $memory);

                    yield ['type' => 'stopped'];

                    return;
                }

                if ($event instanceof TextDelta) {
                    // SDK memisahkan teks sebelum dan sesudah pemakaian alat dengan satu baris kosong.
                    $delta = ($startsNewPart && $partial !== '' ? "\n\n" : '').$event->delta;
                    $startsNewPart = false;
                    $partial .= $delta;

                    yield ['type' => 'text', 'delta' => $delta];
                } elseif ($event instanceof ReasoningDelta || $event instanceof ToolCall || $event instanceof ToolResult) {
                    $startsNewPart = $startsNewPart || $event instanceof ToolResult;

                    // Dikirim setiap kali, karena nginx memutus aliran yang diam selama 60 detik.
                    yield ['type' => 'thinking'];
                }
            }

            $this->recorder->recordCompleted($turn, $stream->assistantMessageId, $memory);

            yield ['type' => 'done'];
        } catch (Throwable $exception) {
            $this->errors->log($exception, $provider, $turn->model->model);

            $error = $this->errors->translate($exception, $provider, $turn->model->model, interrupted: $partial !== '');

            $this->recorder->recordFailed($turn, $partial, $error, $memory, $lastMessageId);

            yield ['type' => 'failed', 'message' => $error->message];
        } finally {
            $this->turns->finish($turn->conversationId, $turnId);
        }
    }
}
