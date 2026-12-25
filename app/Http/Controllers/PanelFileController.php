<?php

namespace App\Http\Controllers;

use App\Models\Upload;
use App\Uploads\UploadStore;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Ai\Models\Conversation;

class PanelFileController extends Controller
{
    private const PER_PAGE = 25;

    public function index(Request $request): Response
    {
        $search = $request->string('search')->squish()->limit(100, '')->toString();

        $files = Upload::query()
            ->when($search !== '', fn (Builder $query) => $query->whereRaw("original_name like ? escape '\\'", ['%'.addcslashes($search, '\\%_').'%']))
            ->orderByDesc('created_at')->orderBy('id')
            ->paginate(self::PER_PAGE)->withQueryString();
        $conversations = Conversation::query()->findMany($files->pluck('conversation_id')->filter()->unique(), ['id', 'title'])->keyBy('id');

        return Inertia::render('Panel/Files', [
            'search' => $search,
            'files' => $files->through(fn (Upload $upload): array => [
                ...$upload->summary(),
                'size' => $upload->size,
                'created_at' => $upload->created_at?->toIso8601String(),
                'conversation' => $conversations->get($upload->conversation_id)?->only(['id', 'title']),
            ]),
        ]);
    }

    public function destroy(Request $request, UploadStore $uploads): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'max:'.self::PER_PAGE], 'ids.*' => ['string']])['ids'];
        $uploads->deleteMany($ids);

        return back()->with('notice', count($ids).' file dihapus.');
    }
}
