<?php

namespace App\Http\Controllers;

use App\Models\BrowserAction;
use App\Models\Command;
use App\Models\DesktopAction;
use App\Models\FilePlan;
use App\Models\ToolUse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Ai\Models\Conversation;

/**
 * Perintah, rencana file, pemakaian alat, dan tindakan di browser atau aplikasi yang pernah diajukan model. Hanya untuk dilihat.
 */
class PanelHistoryController extends Controller
{
    private const PER_PAGE = 25;

    public function index(): Response
    {
        $rows = DB::table('commands')->select('id', 'conversation_id', 'created_at')->selectRaw("'command' as kind")
            ->unionAll(DB::table('file_plans')->select('id', 'conversation_id', 'created_at')->selectRaw("'plan' as kind"))
            ->unionAll(DB::table('tool_uses')->select('id', 'conversation_id', 'created_at')->selectRaw("'tool' as kind"))
            // Langkah biasa di browser dan aplikasi cukup terlihat di percakapannya.
            ->unionAll(DB::table('browser_actions')->whereNotNull('asks')->select('id', 'conversation_id', 'created_at')->selectRaw("'browser' as kind"))
            ->unionAll(DB::table('desktop_actions')->whereNotNull('asks')->select('id', 'conversation_id', 'created_at')->selectRaw("'desktop' as kind"))
            ->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        $ids = fn (string $kind): array => $rows->where('kind', $kind)->pluck('id')->all();
        $records = [
            'command' => Command::query()->findMany($ids('command'))->keyBy('id'),
            'plan' => FilePlan::query()->with('items')->findMany($ids('plan'))->keyBy('id'),
            'browser' => BrowserAction::query()->findMany($ids('browser'))->keyBy('id'),
            'desktop' => DesktopAction::query()->findMany($ids('desktop'))->keyBy('id'),
            'tool' => ToolUse::query()->with('tool')->findMany($ids('tool'))->keyBy('id'),
        ];
        $conversations = Conversation::query()->findMany($rows->pluck('conversation_id')->unique(), ['id', 'title'])->keyBy('id');

        return Inertia::render('Panel/History', [
            'actions' => $rows->through(fn (object $row): array => [
                'kind' => $row->kind,
                'created_at' => $records[$row->kind]->get($row->id)?->created_at?->toIso8601String(),
                'conversation' => $conversations->get($row->conversation_id)?->only(['id', 'title']),
                'details' => $records[$row->kind]->get($row->id)?->summary(),
            ]),
        ]);
    }
}
