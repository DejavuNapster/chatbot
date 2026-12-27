<?php

namespace App\Http\Controllers;

use App\Models\DesktopApp;
use App\Models\Setting;
use App\Pc\PcAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Pengaturan aplikasi yang boleh dipakai model.
 */
class DesktopController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $request->validate(['access' => ['required', Rule::enum(PcAccess::class)]]);

        Setting::setDesktopAccess($request->enum('access', PcAccess::class));

        return back()->with('notice', 'Perubahan disimpan.');
    }

    public function pictures(Request $request): RedirectResponse
    {
        $request->validate(['enabled' => ['required', 'boolean']]);

        Setting::setUsesPictures($request->boolean('enabled'));

        return back()->with('notice', 'Perubahan disimpan.');
    }

    /** Cabut izin satu aplikasi di percakapannya. */
    public function revoke(DesktopApp $app): RedirectResponse
    {
        $app->delete();

        return back()->with('notice', "Izin untuk {$app->name} dicabut.");
    }
}
