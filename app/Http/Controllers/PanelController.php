<?php

namespace App\Http\Controllers;

use App\Models\Memory;
use App\Models\Provider;
use App\Models\Skill;
use App\Panel\AnswerStatistics;
use App\Panel\StorageUse;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Ai\Models\Conversation;

class PanelController extends Controller
{
    public function index(AnswerStatistics $answers, StorageUse $storage): Response
    {
        return Inertia::render('Panel/Overview', [
            'counts' => [
                'conversations' => Conversation::query()->count(),
                'memories' => Memory::query()->count(),
                'skills' => Skill::query()->count(),
            ],
            'storage' => $storage->bytes(),
            'days' => $answers->perDay(),
            'models' => $answers->perModel(),
            'accounts' => Provider::query()->where('is_active', true)->orderBy('id')->get()
                ->filter(fn (Provider $provider): bool => $provider->driver->usesAccount())
                ->map(fn (Provider $provider): array => ['driver' => $provider->driver->value, 'name' => $provider->name])->values(),
        ]);
    }
}
