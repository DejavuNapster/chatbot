<?php

namespace App\Http\Controllers;

use App\Chat\ConversationPresenter;
use App\Chat\Proposals;
use App\Chat\TurnRegistry;
use App\Files\PlanRunner;
use App\Memory\MemoryStore;
use App\Models\ProviderModel;
use App\Models\Skill;
use App\Pc\CommandRunner;
use App\Skills\SkillStore;
use App\Uploads\UploadStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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

    public function show(Conversation $conversation, PlanRunner $plans, CommandRunner $commands): Response
    {
        $plans->recover($conversation->id);
        $commands->recover($conversation->id);

        return $this->page($conversation);
    }

    public function update(Request $request, Conversation $conversation): RedirectResponse
    {
        $details = $request->validate(
            ['title' => ['required', 'string', 'max:255']],
            ['title.required' => 'Judul tidak boleh kosong.'],
        );

        // Mengganti judul bukan aktivitas obrolan, jadi urutan daftar tidak berubah.
        $conversation->timestamps = false;
        $conversation->update($details);

        return back();
    }

    public function destroy(Conversation $conversation, UploadStore $uploads, MemoryStore $memories, SkillStore $skills, Proposals $proposals): RedirectResponse
    {
        $memories->releaseConversation($conversation->id);
        $skills->releaseConversation($conversation->id);
        $uploads->deleteForConversation($conversation->id);
        $proposals->deleteForConversation($conversation->id);
        $conversation->messages()->delete();
        $conversation->delete();

        return to_route('chat.index');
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
                    'is_local' => $model->provider->is_local,
                ]),
            'selectedModelId' => fn () => $this->presenter->selectedModelId($conversation),
            'skills' => fn () => Skill::query()->orderByRaw('lower(name)')->get(['id', 'name', 'when_to_use', 'local_only']),
            'uploadLimits' => fn () => [
                'extensions' => UploadStore::EXTENSIONS,
                'maxKilobytes' => config('chat.uploads.max_kilobytes'),
                'maxPerMessage' => config('chat.uploads.max_per_message'),
            ],
        ]);
    }
}
