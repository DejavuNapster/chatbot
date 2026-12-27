<?php

namespace App\Http\Controllers;

use App\Browser\BrowserSettings;
use App\Chat\ConversationActivity;
use App\Chat\ConversationPresenter;
use App\Chat\ConversationRemover;
use App\Chat\TurnRegistry;
use App\Desktop\DesktopSettings;
use App\Files\PlanRunner;
use App\Models\Folder;
use App\Models\ProviderModel;
use App\Models\Setting;
use App\Models\Skill;
use App\Models\ToolServer;
use App\Pc\CommandRunner;
use App\Uploads\UploadStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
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

    /** Hanya pengguna yang bisa mengubah mode izin, dan berlaku mulai usulan berikutnya. */
    public function mode(Request $request, Conversation $conversation): HttpResponse
    {
        $conversation->timestamps = false;
        $conversation->update($request->validate(['is_automatic' => ['required', 'boolean']]));

        return response()->noContent();
    }

    public function destroy(Conversation $conversation, ConversationRemover $remover): RedirectResponse
    {
        return $remover->remove($conversation)
            ? to_route('chat.index')
            : back()->with('problem', ConversationActivity::BUSY);
    }

    private function page(?Conversation $conversation): Response
    {
        return Inertia::render('Chat', [
            'conversations' => fn () => Conversation::query()->orderByDesc('updated_at')->get(['id', 'title']),
            'conversation' => fn () => $conversation === null ? null : [...$conversation->only(['id', 'title']), 'is_automatic' => (bool) $conversation->is_automatic],
            'messages' => fn () => $conversation === null ? [] : $this->presenter->messages($conversation),
            'activeTurn' => fn () => $conversation === null ? null : $this->turns->active($conversation->id),
            'models' => fn () => ProviderModel::usable()->with('provider')->orderBy('provider_id')->orderBy('model')->get()
                ->map(fn (ProviderModel $model): array => [
                    'id' => $model->id,
                    'name' => $model->shortName(),
                    'provider' => $model->provider->name,
                    'supports_images' => $model->supports_images,
                    'is_local' => $model->provider->is_local,
                    'is_extra' => $model->is_extra,
                    // Untuk varian, effort-nya sudah pasti. Yang lain bisa dipilih.
                    'variant' => $model->variant()['effort'] ?? null,
                    'efforts' => $model->choices(),
                    'account' => $model->provider->driver->usesAccount() ? $model->provider->driver : null,
                ]),
            'undescribedProviders' => fn () => ProviderModel::usable()->whereNull('details_at')->distinct()->pluck('provider_id'),
            'selectedEffort' => fn () => $this->presenter->selectedEffort($conversation),
            'canChangeFiles' => fn () => Folder::query()->where('can_write', true)->exists(),
            'selectedModelId' => fn () => $this->presenter->selectedModelId($conversation),
            'skills' => fn () => Skill::query()->orderByRaw('lower(name)')->get(['id', 'name', 'when_to_use', 'local_only']),
            // Hanya diminta selama jendela pengelolanya terbuka di atas obrolan.
            'installed' => Inertia::optional(fn (): array => ['skills' => Skill::summaries(), 'servers' => ToolServer::summaries()]),
            'computer' => Inertia::optional(fn (): array => ['folders' => Folder::summaries(), 'pcAccess' => Setting::pcAccess(), 'commandAccess' => Setting::commandAccess(), 'browser' => BrowserSettings::summary($conversation?->id), 'desktop' => DesktopSettings::summary($conversation?->id)]),
            'uploadLimits' => fn () => [
                'extensions' => UploadStore::EXTENSIONS,
                'maxKilobytes' => config('chat.uploads.max_kilobytes'),
                'maxPerMessage' => config('chat.uploads.max_per_message'),
            ],
        ]);
    }
}
