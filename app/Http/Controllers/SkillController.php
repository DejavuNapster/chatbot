<?php

namespace App\Http\Controllers;

use App\Http\Requests\SkillRequest;
use App\Models\Skill;
use App\Models\SkillFile;
use App\Skills\SkillStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response as PlainResponse;
use Inertia\Inertia;
use Inertia\Response;

class SkillController extends Controller
{
    public function __construct(private readonly SkillStore $skills) {}

    public function index(): Response
    {
        return Inertia::render('Skills', [
            'skills' => Skill::query()->with(['conversation:id,title', 'files:id,skill_id,path'])->orderByRaw('lower(name)')->get()
                ->map(fn (Skill $skill): array => [
                    ...$skill->only(['id', 'name', 'when_to_use', 'steps', 'local_only']),
                    'files' => $skill->files->map->only(['id', 'path'])->all(),
                    'conversation' => $skill->conversation?->only(['id', 'title']),
                ]),
            'limit' => config('chat.skills.max_count'),
        ]);
    }

    public function store(SkillRequest $request): RedirectResponse
    {
        $this->skills->write(new Skill, $request->validated());

        return back();
    }

    public function update(SkillRequest $request, Skill $skill): RedirectResponse
    {
        $this->skills->write($skill, $request->validated());

        return back();
    }

    /** Isi berkas pendukung sebagai teks biasa, supaya tidak pernah dijalankan browser. */
    public function file(Skill $skill, SkillFile $file): PlainResponse
    {
        abort_unless($file->skill_id === $skill->id, 404);

        return response($file->content, headers: ['Content-Type' => 'text/plain; charset=utf-8', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function destroy(Skill $skill): RedirectResponse
    {
        $skill->delete();

        return back();
    }
}
