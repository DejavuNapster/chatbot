<?php

namespace App\Http\Controllers;

use App\Browser\BrowserProgram;
use App\Chat\ConversationActivity;
use App\Models\BrowserSite;
use App\Models\Setting;
use App\Pc\PcAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Pengaturan browser yang dipakai model.
 */
class BrowserController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $request->validate(['access' => ['required', Rule::enum(PcAccess::class)]]);

        Setting::setBrowserAccess($request->enum('access', PcAccess::class));

        return back()->with('notice', 'Perubahan disimpan.');
    }

    /** Cabut izin satu situs di percakapannya. */
    public function revoke(BrowserSite $site): RedirectResponse
    {
        $site->delete();

        return back()->with('notice', "Izin untuk {$site->site} dicabut.");
    }

    /** Hapus semua login, cookie, dan riwayat di browser AI. Browser harian pengguna tidak tersentuh. */
    public function destroy(BrowserProgram $browser, ConversationActivity $activity): RedirectResponse
    {
        if ($activity->isAnyBusy()) {
            return back()->with('problem', 'Masih ada percakapan yang bekerja. Tunggu sampai selesai, lalu coba lagi.');
        }

        return $browser->forget()
            ? back()->with('notice', 'Data browser AI dihapus.')
            : back()->with('problem', 'Sebagian data masih dipakai. Tutup jendela browser AI, lalu coba lagi.');
    }
}
