<?php

namespace App\Http\Controllers;

use App\Http\Requests\SkillRequest;
use App\Models\Skill;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class SkillController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Skills', [
            'skills' => Skill::query()->with('conversation:id,title')->orderByRaw('lower(name)')->get()
                ->map(fn (Skill $skill): array => [
                    ...$skill->only(['id', 'name', 'when_to_use', 'steps', 'local_only']),
                    'conversation' => $skill->conversation?->only(['id', 'title']),
                ]),
            'limit' => config('chat.skills.max_count'),
        ]);
    }

    public function store(SkillRequest $request): RedirectResponse
    {
        Skill::query()->create($request->validated());

        return back();
    }

    public function update(SkillRequest $request, Skill $skill): RedirectResponse
    {
        $skill->update($request->validated());

        return back();
    }

    public function destroy(Skill $skill): RedirectResponse
    {
        $skill->delete();

        return back();
    }
}
