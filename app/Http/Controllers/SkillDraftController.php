<?php

namespace App\Http\Controllers;

use App\Http\Requests\SkillRequest;
use App\Models\SkillDraft;
use App\Skills\SkillStore;
use Illuminate\Http\RedirectResponse;

class SkillDraftController extends Controller
{
    public function __construct(private readonly SkillStore $store) {}

    public function save(SkillRequest $request, SkillDraft $draft): RedirectResponse
    {
        return $this->store->save($draft, $request->validated())
            ? back()
            : back()->with('problem', 'Skill ini sudah berubah sejak draf disusun. Minta model menyusunnya lagi, atau ubah di halaman Skill.');
    }

    public function discard(SkillDraft $draft): RedirectResponse
    {
        $this->store->discard($draft);

        return back();
    }
}
