<?php

namespace App\Http\Controllers;

use App\Browser\BrowserActionStore;
use App\Browser\BrowserRunner;
use App\Models\BrowserAction;
use App\Models\Setting;
use App\Pc\CommandStatus;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Keputusan pengguna atas situs dan tindakan yang diminta model di browser.
 */
class BrowserActionController extends Controller
{
    public function __construct(private readonly BrowserActionStore $actions) {}

    /** Baru menjawab setelah tindakannya selesai. */
    public function run(BrowserAction $action, BrowserRunner $runner): Response
    {
        if ($action->status === CommandStatus::Pending && ! Setting::browserAccess()->allows($action->is_local)) {
            throw ValidationException::withMessages(['browser' => 'Browser sudah dimatikan untuk model ini. Nyalakan lagi lewat tombol +, lalu Izin PC.']);
        }

        $this->finishEvenIfClosed();
        $runner->run($action);

        return response()->noContent();
    }

    public function stop(BrowserAction $action): Response
    {
        $this->actions->stop($action);

        return response()->noContent();
    }

    public function decline(BrowserAction $action): Response
    {
        $this->actions->decline($action);

        return response()->noContent();
    }
}
