<?php

namespace App\Http\Controllers;

use App\Ai\Effort;
use App\Chat\PendingTurn;
use App\Chat\Proposals;
use App\Chat\SendMessage;
use App\Chat\TurnRecorder;
use App\Chat\TurnRegistry;
use App\Http\Requests\SendMessageRequest;
use App\Models\ProviderModel;
use App\Models\Upload;
use App\Skills\SkillCall;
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

        return $this->stream(new PendingTurn($request->user(), $conversationId, $text, $request->chosenUploads(), $request->chosenModel(), effort: $request->chosenEffort()));
    }

    public function retry(Request $request, Conversation $conversation): StreamedResponse
    {
        $model = ProviderModel::usable()->with('provider')->find($request->integer('model_id'))
            ?? throw ValidationException::withMessages(['model_id' => 'Model ini tidak tersedia. Pilih model lain.']);

        $effort = $request->enum('effort', Effort::class);

        if ($effort !== null && ! $model->accepts($effort)) {
            throw ValidationException::withMessages(['effort' => 'Model ini tidak mendukung tingkat effort itu. Pilih tingkat lain.']);
        }

        // Diperiksa sebelum giliran gagalnya dihapus, karena model penggantinya bisa model online.
        $question = $conversation->messages()->where('role', 'user')->orderByDesc('id')->value('content');

        if ($problem = SkillCall::problemFor((string) $question, $model)) {
            throw ValidationException::withMessages(['model_id' => $problem]);
        }

        $failed = $this->recorder->takeBackFailedTurn($conversation->id)
            ?? throw ValidationException::withMessages(['conversation_id' => 'Tidak ada pesan gagal yang bisa dikirim ulang.']);

        return $this->stream(new PendingTurn($request->user(), $conversation->id, $failed['text'], $failed['uploads'], $model, effort: $effort));
    }

    /**
     * Lanjutkan jawaban yang dijeda, setelah pengguna memutuskan semua usulannya.
     */
    public function resume(Request $request, Conversation $conversation, Proposals $proposals, TurnRegistry $turns): StreamedResponse
    {
        $answer = $conversation->messages()->orderByDesc('id')->first();

        if ($answer === null || ! $proposals->canResume($answer) || $turns->active($conversation->id) !== null) {
            throw ValidationException::withMessages(['conversation_id' => 'Tidak ada jawaban yang bisa dilanjutkan.']);
        }

        // Data dari folder rahasia atau hasil perintah tidak boleh berpindah ke model lain di tengah jawaban.
        $model = ProviderModel::thatAnswered($answer->meta);

        if ($model === null || $model->provider->is_local !== ($answer->meta['local'] ?? null)) {
            throw ValidationException::withMessages(['conversation_id' => 'Model yang mengajukannya sudah tidak tersedia. Kirim pesan baru untuk melanjutkan.']);
        }

        return $this->stream(new PendingTurn($request->user(), $conversation->id, '', collect(), $model, $answer, Effort::tryFrom($answer->meta['effort'] ?? '')));
    }

    public function stop(string $turn, TurnRegistry $turns): Response
    {
        $turns->requestStop($turn);

        return response()->noContent();
    }

    private function stream(PendingTurn $turn): StreamedResponse
    {
        $this->finishEvenIfClosed();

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
