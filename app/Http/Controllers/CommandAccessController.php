<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Pc\PcAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CommandAccessController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $request->validate(['access' => ['required', Rule::enum(PcAccess::class)]]);

        Setting::setCommandAccess($request->enum('access', PcAccess::class));

        return back()->with('notice', 'Perubahan disimpan.');
    }
}
