<?php

namespace App\Http\Controllers;

use App\Ai\ErrorTranslator;
use App\Chat\Compactor;
use App\Chat\ContextMeter;
use App\Chat\PendingTurn;
use App\Chat\Proposals;
use App\Chat\TurnContext;
use App\Chat\TurnRegistry;
use App\Models\ProviderModel;
use Generator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Models\Conversation;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Berapa banyak konteks yang terpakai, dan meringkasnya atas permintaan pengguna.
 */
class ContextController extends Controller
{
    public function __construct(
        private readonly ContextMeter $meter,
        private readonly Compactor $compactor,
        private readonly TurnRegistry $turns,
        private readonly ErrorTranslator $errors,
    ) {}

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $turn = $this->turn($request, $conversation);
        $size = $this->meter->measure($turn, TurnContext::for($turn));
        $window = $this->meter->window($turn->model);

        return response()->json([
            'tokens' => $size->tokens,
            'window' => $window,
            'limit' => $this->meter->limit($window),
            'can_compact' => $this->compactor->older($turn, $size, $window)->isNotEmpty(),
        ]);
    }

    public function compact(Request $request, Conversation $conversation, Proposals $proposals): StreamedResponse
    {
        $turn = $this->turn($request, $conversation);
        $last = $conversation->messages()->orderByDesc('id')->first();

        if ($this->turns->active($conversation->id) !== null || ($last !== null && ($proposals->isUndecided($last->id) || $proposals->canResume($last)))) {
            throw ValidationException::withMessages(['conversation_id' => 'Percakapan ini masih bekerja. Tunggu sampai selesai, lalu ringkas lagi.']);
        }

        return $this->streamEvents($this->events($turn));
    }

    /**
     * @return Generator<int, array<string, mixed>>
     */
    private function events(PendingTurn $turn): Generator
    {
        $turnId = $this->turns->start($turn);

        try {
            yield ['type' => 'started', 'turn_id' => $turnId, 'conversation_id' => $turn->conversationId];

            $size = $this->meter->measure($turn, TurnContext::for($turn));
            yield from $this->compactor->compact($turn, $size, $this->meter->window($turn->model), fn (): bool => $this->turns->stopRequested($turnId));

            yield ['type' => 'done'];
        } catch (Throwable $exception) {
            $this->errors->log($exception, $turn->model->provider, $turn->model->model);

            yield ['type' => 'failed', 'message' => $this->errors->translate($exception, $turn->model->provider, $turn->model->model)->message];
        } finally {
            $this->turns->finish($turn->conversationId, $turnId);
        }
    }

    private function turn(Request $request, Conversation $conversation): PendingTurn
    {
        $model = ProviderModel::usable()->with('provider')->find($request->integer('model_id'))
            ?? throw ValidationException::withMessages(['model_id' => 'Model ini tidak tersedia. Pilih model lain.']);

        return new PendingTurn($request->user(), $conversation->id, '', collect(), $model);
    }
}
