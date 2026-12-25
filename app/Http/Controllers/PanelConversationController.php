<?php

namespace App\Http\Controllers;

use App\Chat\ConversationRemover;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Ai\Models\Conversation;

class PanelConversationController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): Response
    {
        $search = $request->string('search')->squish()->limit(100, '')->toString();
        $pattern = '%'.addcslashes($search, '\\%_').'%';

        return Inertia::render('Panel/Conversations', [
            'search' => $search,
            'conversations' => Conversation::query()
                ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                    ->whereRaw("title like ? escape '\\'", [$pattern])
                    ->orWhereHas('messages', fn (Builder $query) => $query->whereRaw("content like ? escape '\\'", [$pattern]))))
                ->withCount('messages')
                ->orderByDesc('updated_at')->orderBy('id')
                ->paginate(self::PER_PAGE)->withQueryString()
                ->through(fn (Conversation $conversation): array => [
                    ...$conversation->only(['id', 'title', 'messages_count']),
                    'updated_at' => $conversation->updated_at?->toIso8601String(),
                ]),
        ]);
    }

    public function destroy(Request $request, ConversationRemover $remover): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:'.self::PER_PAGE], 'ids.*' => ['string']])['ids'];

        [$removed, $busy] = Conversation::query()->findMany($ids)->partition($remover->remove(...));

        return back()->with([
            'notice' => $removed->isEmpty() ? null : "{$removed->count()} percakapan dihapus.",
            'problem' => $busy->isEmpty() ? null : "{$busy->count()} percakapan tidak dihapus karena masih bekerja. Tunggu sampai selesai atau hentikan dulu.",
        ]);
    }
}
