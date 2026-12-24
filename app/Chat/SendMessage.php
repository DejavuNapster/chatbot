<?php

namespace App\Chat;

use App\Ai\ChatAgent;
use App\Ai\ErrorTranslator;
use App\Ai\ProviderRegistry;
use Generator;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\TextDelta;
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
        $partial = '';

        try {
            yield ['type' => 'started', 'turn_id' => $turnId, 'conversation_id' => $turn->conversationId];

            $stream = (new ChatAgent($turn->model->model, $turn->model->supports_images))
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
                    $this->recorder->recordStopped($turn, $partial);

                    yield ['type' => 'stopped'];

                    return;
                }

                if ($event instanceof TextDelta) {
                    $partial .= $event->delta;

                    yield ['type' => 'text', 'delta' => $event->delta];
                } elseif ($event instanceof ReasoningDelta) {
                    // Dikirim setiap kali, karena nginx memutus aliran yang diam selama 60 detik.
                    yield ['type' => 'thinking'];
                }
            }

            $this->recorder->rememberChosenModel($stream->assistantMessageId, $turn->model);

            yield ['type' => 'done'];
        } catch (Throwable $exception) {
            $this->errors->log($exception, $provider, $turn->model->model);

            $error = $this->errors->translate($exception, $provider, $turn->model->model, interrupted: $partial !== '');

            $this->recorder->recordFailed($turn, $partial, $error);

            yield ['type' => 'failed', 'message' => $error->message];
        } finally {
            $this->turns->finish($turn->conversationId, $turnId);
        }
    }
}
