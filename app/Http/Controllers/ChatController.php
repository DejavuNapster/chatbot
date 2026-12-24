<?php

namespace App\Http\Controllers;

use App\Chat\ConversationPresenter;
use App\Chat\TurnRegistry;
use App\Models\ProviderModel;
use App\Uploads\UploadStore;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Ai\Models\Conversation;

class ChatController extends Controller
{
    public function __construct(
        private readonly ConversationPresenter $presenter,
        private readonly TurnRegistry $turns,
    ) {}

    public function index(): Response
    {
        return $this->page(null);
    }

    public function show(Conversation $conversation): Response
    {
        return $this->page($conversation);
    }

    private function page(?Conversation $conversation): Response
    {
        return Inertia::render('Chat', [
            'conversations' => fn () => Conversation::query()->orderByDesc('updated_at')->get(['id', 'title']),
            'conversation' => fn () => $conversation?->only(['id', 'title']),
            'messages' => fn () => $conversation === null ? [] : $this->presenter->messages($conversation),
            'activeTurn' => fn () => $conversation === null ? null : $this->turns->active($conversation->id),
            'models' => fn () => ProviderModel::usable()->with('provider')->orderBy('provider_id')->orderBy('model')->get()
                ->map(fn (ProviderModel $model): array => [
                    'id' => $model->id,
                    'name' => $model->displayName(),
                    'provider' => $model->provider->name,
                    'supports_images' => $model->supports_images,
                ]),
            'selectedModelId' => fn () => $this->presenter->selectedModelId($conversation),
            'uploadLimits' => fn () => [
                'extensions' => UploadStore::EXTENSIONS,
                'maxKilobytes' => config('chat.uploads.max_kilobytes'),
                'maxPerMessage' => config('chat.uploads.max_per_message'),
            ],
        ]);
    }
}
