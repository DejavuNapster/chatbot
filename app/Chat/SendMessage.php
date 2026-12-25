<?php

namespace App\Chat;

use App\Ai\ChatAgent;
use App\Ai\ErrorTranslator;
use App\Ai\ProviderRegistry;
use App\Ai\ToolActivity;
use App\Files\TurnFiles;
use App\Memory\TurnMemory;
use App\Pc\TurnCommands;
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
        $files = TurnFiles::for($turn);
        $commands = TurnCommands::for($turn, $files);
        $memory = TurnMemory::for($turn, $files);
        $lastMessageId = $this->recorder->lastMessageId($turn->conversationId);
        $partial = '';
        $startsNewPart = false;

        try {
            yield ['type' => 'started', 'turn_id' => $turnId, 'conversation_id' => $turn->conversationId];

            $stream = (new ChatAgent($turn->model, $memory, $files, $commands, isResuming: $turn->resumes !== null))
                ->continue($turn->conversationId, as: $turn->user)
                ->stream(
                    $turn->resumes === null ? $turn->text : $this->decisions($turn->resumes),
                    $turn->attachments(),
                    provider: $this->registry->register($provider),
                    model: $turn->model->model,
                    timeout: (int) config('chat.request_timeout'),
                );

            foreach ($stream as $event) {
                if ($this->turns->stopRequested($turnId)) {
                    $this->recorder->recordStopped($turn, $partial, $memory, $files);

                    yield ['type' => 'stopped'];

                    return;
                }

                if ($event instanceof TextDelta) {
                    // SDK memisahkan teks sebelum dan sesudah pemakaian alat dengan satu baris kosong.
                    $delta = ($startsNewPart && $partial !== '' ? "\n\n" : '').$event->delta;
                    $startsNewPart = false;
                    $partial .= $delta;

                    yield ['type' => 'text', 'delta' => $delta];
                } elseif ($event instanceof ToolInputStart) {
                    yield ['type' => 'thinking', 'activity' => ToolActivity::describe($event->toolName, [])];
                } elseif ($event instanceof ToolInputDelta) {
                    // Menulis rencana untuk banyak file bisa lebih lama daripada batas diam nginx.
                    yield ['type' => 'progress'];
                } elseif ($event instanceof ToolCall) {
                    yield ['type' => 'thinking', 'activity' => ToolActivity::describe($event->toolCall->name, $event->toolCall->arguments)];
                } elseif ($event instanceof ToolResult) {
                    $startsNewPart = true;

                    // Jenisnya berbeda supaya keterangan alat tetap tampil selama model mengolah hasilnya.
                    yield ['type' => 'progress'];
                } elseif ($event instanceof ReasoningDelta) {
                    // Dikirim setiap kali, karena nginx memutus aliran yang diam selama 60 detik.
                    yield ['type' => 'thinking'];
                }
            }

            $this->recorder->recordCompleted($turn, $stream->assistantMessageId, $memory, $files);

            yield ['type' => 'done'];
        } catch (Throwable $exception) {
            $this->errors->log($exception, $provider, $turn->model->model);

            $error = $this->errors->translate($exception, $provider, $turn->model->model, interrupted: $partial !== '');

            $this->recorder->recordFailed($turn, $partial, $error, $memory, $files, $lastMessageId);

            yield ['type' => 'failed', 'message' => $error->message];
        } finally {
            $this->turns->finish($turn->conversationId, $turnId);
        }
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
