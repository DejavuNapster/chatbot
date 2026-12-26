<?php

namespace App\Http\Controllers;

use App\Chat\ConversationActivity;
use App\Chat\MessageRemover;
use App\Http\Requests\EditMessageRequest;
use Illuminate\Http\RedirectResponse;
use Laravel\Ai\Models\Conversation;

class MessageController extends Controller
{
    /** Hapus satu pesan pengguna beserta jawabannya. */
    public function destroy(Conversation $conversation, string $message, ConversationActivity $activity, MessageRemover $remover): RedirectResponse
    {
        $question = $conversation->messages()->where('role', 'user')->find($message);

        if ($question === null) {
            return back()->with('problem', EditMessageRequest::MISSING);
        }

        if ($activity->isBusy($conversation->id)) {
            return back()->with('problem', ConversationActivity::BUSY);
        }

        $remover->removeTurn($question);

        return back();
    }
}
