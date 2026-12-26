<?php

namespace App\Http\Controllers;

use App\Chat\ContextMeter;
use App\Chat\PendingTurn;
use App\Chat\TurnContext;
use App\Models\ProviderModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Models\Conversation;

/**
 * Berapa banyak konteks yang terpakai.
 */
class ContextController extends Controller
{
    public function __construct(
        private readonly ContextMeter $meter,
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
        ]);
    }

    private function turn(Request $request, Conversation $conversation): PendingTurn
    {
        $model = ProviderModel::usable()->with('provider')->find($request->integer('model_id'))
            ?? throw ValidationException::withMessages(['model_id' => 'Model ini tidak tersedia. Pilih model lain.']);

        return new PendingTurn($request->user(), $conversation->id, '', collect(), $model);
    }
}
