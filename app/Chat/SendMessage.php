<?php

namespace App\Chat;

use App\Ai\ChatAgent;
use App\Ai\ErrorTranslator;
use App\Ai\ProviderRegistry;
use App\Ai\ToolActivity;
use App\Programs\AccountPrograms;
use App\Programs\ProgramTurn;
use App\Programs\Waiting;
use Generator;
use Laravel\Ai\Approvals\Decision;
use Laravel\Ai\Approvals\Decisions;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Streaming\Events\ReasoningDelta;
use Laravel\Ai\Streaming\Events\TextDelta;
use Laravel\Ai\Streaming\Events\ToolCall;
use Laravel\Ai\Streaming\Events\ToolInputDelta;
use Laravel\Ai\Streaming\Events\ToolInputStart;
use Laravel\Ai\Streaming\Events\ToolResult;
use Throwable;

class SendMessage
{
    public function __construct(
        private readonly ProviderRegistry $registry,
        private readonly TurnRegistry $turns,
        private readonly TurnRecorder $recorder,
        private readonly Proposals $proposals,
        private readonly ErrorTranslator $errors,
        private readonly AccountPrograms $programs,
        private readonly ContextMeter $meter,
        private readonly Compactor $compactor,
    ) {}

    /**
     * Jalankan satu giliran obrolan dan kirim kejadiannya satu per satu.
     *
     * @return Generator<int, array<string, mixed>>
     */
    public function handle(PendingTurn $turn): Generator
    {
        $turnId = $this->turns->start($turn);

        if ($turn->resumes === null) {
            $this->proposals->cancelPending($turn->conversationId);
        }

        $provider = $turn->model->provider;
        $context = TurnContext::for($turn);
        $lastMessageId = $this->recorder->lastMessageId($turn->conversationId);
        $partial = '';
        $startsNewPart = false;
        $answered = null;
        $size = null;
        $usedTools = false;

        try {
            yield ['type' => 'started', 'turn_id' => $turnId, 'conversation_id' => $turn->conversationId];

            if ($turn->resumes === null) {
                $size = yield from $this->makeRoom($turn, $context, $turnId);

                if ($this->turns->stopRequested($turnId)) {
                    $this->recorder->recordStopped($turn, '', $context);

                    yield ['type' => 'stopped'];

                    return;
                }
            }

            $agent = (new ChatAgent($turn->model, $context, $turn->resumes !== null, $turn->effort))->continue($turn->conversationId, as: $turn->user);
            $program = $this->programs->for($provider->driver);
            $answered = $program === null ? null : ProgramTurn::start($program, $turn, $agent);
            $stream = $answered?->answer ?? $agent->stream(
                $turn->resumes === null ? $turn->text : $this->decisions($turn->resumes),
                $turn->attachments(),
                provider: $this->registry->register($provider),
                model: $turn->model->model,
                timeout: (int) config('chat.request_timeout'),
            );

            foreach ($stream as $event) {
                if ($this->turns->stopRequested($turnId)) {
                    $this->recorder->recordStopped($turn, $partial, $context);

                    yield ['type' => 'stopped'];

                    return;
                }

                if (($event instanceof TextDelta || $event instanceof ToolInputStart || $event instanceof ToolCall) && $seconds = $context->thinking->end()) {
                    yield ['type' => 'thought', 'seconds' => $seconds];
                }

                if ($event instanceof TextDelta) {
                    // SDK memisahkan teks sebelum dan sesudah pemakaian alat dengan satu baris kosong.
                    $delta = ($startsNewPart && $partial !== '' ? "\n\n" : '').$event->delta;
                    $startsNewPart = false;
                    $partial .= $delta;

                    yield ['type' => 'text', 'delta' => $delta];
                } elseif ($event instanceof ToolInputStart) {
                    yield ['type' => 'thinking', 'activity' => $this->activity($context, $event->toolName)];
                } elseif ($event instanceof ToolInputDelta) {
                    // Menulis rencana untuk banyak file bisa lebih lama daripada batas diam nginx.
                    yield ['type' => 'progress'];
                } elseif ($event instanceof ToolCall) {
                    $usedTools = true;

                    yield ['type' => 'thinking', 'activity' => $this->activity($context, $event->toolCall->name, $event->toolCall->arguments)];
                } elseif ($event instanceof ToolResult) {
                    $startsNewPart = true;

                    // Jenisnya berbeda supaya keterangan alat tetap tampil selama model mengolah hasilnya.
                    yield ['type' => 'progress'];
                } elseif ($event instanceof ReasoningDelta) {
                    // Dikirim setiap kali, karena nginx memutus aliran yang diam selama 60 detik.
                    yield ['type' => 'thinking', 'delta' => $context->thinking->add($event->delta)];
                } elseif ($event instanceof Waiting) {
                    yield ['type' => 'progress'];
                }
            }

            if ($answered === null) {
                $this->recorder->recordCompleted($turn, $stream->assistantMessageId, $context);
            } else {
                $this->recorder->recordAnswered($turn, $partial, $answered->steps(), $answered->answer->isPaused(), $context);
            }

            if ($size !== null) {
                // SDK menjumlahkan semua langkah, jadi angkanya hanya berguna kalau langkahnya satu.
                $this->meter->learn($turn, $size, $answered === null ? ($usedTools ? null : $stream->usage?->inputTokens) : $answered->answer->usage()->inputTokens);
            }

            yield ['type' => 'done'];
        } catch (Throwable $exception) {
            $this->errors->log($exception, $provider, $turn->model->model);

            $error = $this->errors->translate($exception, $provider, $turn->model->model, interrupted: $partial !== '');

            $this->recorder->recordFailed($turn, $partial, $error, $context, $lastMessageId);

            yield ['type' => 'failed', 'message' => $error->message];
        } finally {
            $answered?->answer->usage()->saveTo($turn->model);
            $answered?->answer->stop();
            $context->tools->close();
            $context->browser->close();
            $this->turns->finish($turn->conversationId, $turnId);
        }
    }

    /**
     * Ringkas bagian awal percakapan kalau pesan ini membuatnya terlalu panjang.
     *
     * @return Generator<int, array<string, mixed>, mixed, PromptSize>
     */
    private function makeRoom(PendingTurn $turn, TurnContext $context, string $turnId): Generator
    {
        $size = $this->meter->measure($turn, $context);
        $window = $this->meter->window($turn->model);

        if ($size->tokens <= $this->meter->limit($window)) {
            return $size;
        }

        try {
            yield from $this->compactor->compact($turn, $size, $window, fn (): bool => $this->turns->stopRequested($turnId));

            yield ['type' => 'thinking'];
        } catch (Throwable $exception) {
            if ($window === null || $size->tokens > $window) {
                throw $exception;
            }

            // Pesannya masih muat, jadi lebih baik dijawab daripada digagalkan.
            $this->errors->log($exception, $turn->model->provider, $turn->model->model);
        }

        return $this->meter->measure($turn, $context);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private function activity(TurnContext $context, string $tool, array $arguments = []): ?string
    {
        return ToolActivity::describe($tool, $arguments) ?? $context->tools->activity($tool);
    }

    /**
     * Keputusan pengguna sudah tercatat di usulannya, dan alatnya sendiri yang melaporkannya.
     * Jadi bagi SDK, semua panggilan yang dijeda boleh dilanjutkan.
     */
    private function decisions(ConversationMessage $paused): Decisions
    {
        $waiting = array_filter($paused->tool_calls, PendingApproval::isPending(...));

        return Decisions::from(array_fill_keys(array_column($waiting, 'id'), Decision::approve()));
    }
}
