<?php

namespace App\Http\Controllers;

use App\Http\Requests\MemoryRequest;
use App\Memory\MemoryStore;
use App\Models\Memory;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class MemoryController extends Controller
{
    public function index(MemoryStore $store): Response
    {
        return Inertia::render('Memories', [
            'memories' => Memory::query()->with('conversation:id,title')->orderByDesc('id')->get()
                ->map(fn (Memory $memory): array => [
                    'id' => $memory->id,
                    'text' => $memory->text,
                    'local_only' => $memory->local_only,
                    'conversation' => $memory->conversation?->only(['id', 'title']),
                ]),
            'used' => $store->used(),
            'limits' => [
                'fact' => config('chat.memory.max_fact_length'),
                'total' => config('chat.memory.max_total_length'),
            ],
        ]);
    }

    public function store(MemoryRequest $request): RedirectResponse
    {
        Memory::query()->create($request->validated());

        return back();
    }

    public function update(MemoryRequest $request, Memory $memory): RedirectResponse
    {
        $memory->update($request->validated());

        return back();
    }

    public function destroy(Memory $memory): RedirectResponse
    {
        $memory->delete();

        return back();
    }
}
