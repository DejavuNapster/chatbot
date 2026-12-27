<?php

namespace App\Http\Controllers;

use App\Updates\ReleaseCheck;
use App\Updates\SetupFolder;
use App\Updates\UpdateProblem;
use App\Updates\Updater;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class UpdateController extends Controller
{
    /** Versi barunya sendiri ada di data bersama semua halaman. */
    public function index(ReleaseCheck $releases): Response
    {
        return Inertia::render('Panel/Updates', [
            'version' => config('app.version'),
            'checkedAt' => $releases->checkedAt()?->toIso8601String(),
        ]);
    }

    public function check(ReleaseCheck $releases): HttpResponse
    {
        return $this->orExplain(fn () => $releases->check());
    }

    public function store(ReleaseCheck $releases, Updater $updater): HttpResponse
    {
        $this->ensureInstalled();
        $this->finishEvenIfClosed();

        return $this->orExplain(fn () => $updater->install($releases->newer() ?? throw new UpdateProblem('Tidak ada versi baru untuk dipasang.')));
    }

    public function progress(SetupFolder $folder): JsonResponse
    {
        $this->ensureInstalled();

        return response()->json(['received' => $folder->received()]);
    }

    /** Yang dijalankan dari kode sumber tidak punya program yang bisa diganti pemasang. */
    private function ensureInstalled(): void
    {
        abort_if(config('chat.data_folder') === null, 403);
    }

    private function orExplain(callable $work): HttpResponse
    {
        try {
            $work();
        } catch (UpdateProblem $problem) {
            throw ValidationException::withMessages(['update' => $problem->getMessage()]);
        }

        return response()->noContent();
    }
}
