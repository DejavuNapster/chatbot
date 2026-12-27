<?php

namespace App\Http\Controllers;

use App\Browser\BrowserSettings;
use App\Desktop\DesktopSettings;
use App\Files\FolderPicker;
use App\Http\Requests\FolderRequest;
use App\Models\Folder;
use App\Models\Setting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class FolderController extends Controller
{
    /** Halaman "Folder dan PC": semua yang boleh disentuh model di PC ini. */
    public function index(): Response
    {
        return Inertia::render('Panel/Computer', [
            'folders' => Folder::summaries(),
            'pcAccess' => Setting::pcAccess(),
            'commandAccess' => Setting::commandAccess(),
            'browser' => BrowserSettings::summary(),
            'desktop' => DesktopSettings::summary(),
        ]);
    }

    public function store(FolderRequest $request): RedirectResponse
    {
        Folder::query()->create($request->validated());

        return back()->with('notice', 'Folder ditambahkan.');
    }

    public function update(FolderRequest $request, Folder $folder): RedirectResponse
    {
        $folder->update($request->validated());

        return back()->with('notice', 'Perubahan disimpan.');
    }

    public function destroy(Folder $folder): RedirectResponse
    {
        $folder->delete();

        return back()->with('notice', 'Folder tidak lagi bisa diakses model. Isinya tidak dihapus.');
    }

    /** Isi jendela pemilih folder. */
    public function browse(Request $request, FolderPicker $picker): JsonResponse
    {
        return response()->json($picker->open($request->string('path')->toString()));
    }
}
