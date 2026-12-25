<?php

namespace App\Http\Controllers;

use App\Chat\PendingTurn;
use App\Chat\SendMessage;
use App\Chat\TurnRecorder;
use App\Chat\TurnRegistry;
use App\Files\PlanStore;
use App\Http\Requests\SendMessageRequest;
use App\Models\ProviderModel;
use App\Models\Upload;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Models\Conversation;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TurnController extends Controller
{
    public function __construct(
        private readonly SendMessage $sendMessage,
        private readonly TurnRecorder $recorder,
    ) {}

    public function store(SendMessageRequest $request): StreamedResponse
    {
        $text = $request->string('text')->toString();
        $conversationId = $request->input('conversation_id')
            ?? $this->recorder->openConversation($request->user(), $text);

        Upload::query()->whereKey($request->chosenUploads()->modelKeys())->update(['conversation_id' => $conversationId]);

        return $this->stream(new PendingTurn($request->user(), $conversationId, $text, $request->chosenUploads(), $request->chosenModel()));
    }

    public function retry(Request $request, Conversation $conversation): StreamedResponse
    {
        $model = ProviderModel::usable()->with('provider')->find($request->integer('model_id'))
            ?? throw ValidationException::withMessages(['model_id' => 'Model ini tidak tersedia. Pilih model lain.']);

        $failed = $this->recorder->takeBackFailedTurn($conversation->id)
            ?? throw ValidationException::withMessages(['conversation_id' => 'Tidak ada pesan gagal yang bisa dikirim ulang.']);

        return $this->stream(new PendingTurn($request->user(), $conversation->id, $failed['text'], $failed['uploads'], $model));
    }

    /**
     * Lanjutkan jawaban yang dijeda, setelah pengguna memutuskan semua rencananya.
     */
    public function resume(Request $request, Conversation $conversation, PlanStore $plans, TurnRegistry $turns): StreamedResponse
    {
        $answer = $conversation->messages()->orderByDesc('id')->first();

        if ($answer === null || ! $plans->canResume($answer) || $turns->active($conversation->id) !== null) {
            throw ValidationException::withMessages(['conversation_id' => 'Tidak ada jawaban yang bisa dilanjutkan.']);
        }

        // Hasil bacaan dari folder rahasia tidak boleh berpindah ke model lain di tengah jawaban.
        $model = ProviderModel::thatAnswered($answer->meta);

        if ($model === null || $model->provider->is_local !== ($answer->meta['local'] ?? null)) {
            throw ValidationException::withMessages(['conversation_id' => 'Model yang menyusun rencana ini sudah tidak tersedia. Kirim pesan baru untuk melanjutkan.']);
        }

        return $this->stream(new PendingTurn($request->user(), $conversation->id, '', collect(), $model, $answer));
    }

    public function stop(string $turn, TurnRegistry $turns): Response
    {
        $turns->requestStop($turn);

        return response()->noContent();
    }

    private function stream(PendingTurn $turn): StreamedResponse
    {
        // Menutup tab tidak menghentikan jawaban, dan batas 30 detik bawaan Herd terlalu pendek untuk model AI.
        ignore_user_abort(true);
        set_time_limit(0);

        return response()->stream(function () use ($turn) {
            foreach ($this->sendMessage->handle($turn) as $event) {
                yield 'data: '.json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)."\n\n";
            }
        }, headers: [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-transform',
        ]);
    }
}
