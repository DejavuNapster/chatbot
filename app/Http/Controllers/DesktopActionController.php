<?php

namespace App\Http\Controllers;

use App\Desktop\DesktopActionStore;
use App\Desktop\DesktopRunner;
use App\Desktop\PictureStore;
use App\Models\DesktopAction;
use App\Models\Setting;
use App\Pc\CommandStatus;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Keputusan pengguna atas aplikasi dan tindakan yang diminta model di jendela aplikasi.
 */
class DesktopActionController extends Controller
{
    public function __construct(private readonly DesktopActionStore $actions) {}

    /** Baru menjawab setelah tindakannya selesai. */
    public function run(DesktopAction $action, DesktopRunner $runner): Response
    {
        if ($action->status === CommandStatus::Pending && ! Setting::desktopAccess()->allows($action->is_local)) {
            throw ValidationException::withMessages(['desktop' => 'Memakai aplikasi sudah dimatikan untuk model ini. Nyalakan lagi lewat tombol +, lalu Izin PC.']);
        }

        $this->finishEvenIfClosed();
        $runner->run($action);

        return response()->noContent();
    }

    /** Potongan jendela yang memperlihatkan tempat yang akan diklik. */
    public function picture(DesktopAction $action, PictureStore $pictures): Response
    {
        return response($pictures->cut($action) ?? abort(404), headers: ['Content-Type' => 'image/png', 'Cache-Control' => 'no-store']);
    }

    public function stop(DesktopAction $action): Response
    {
        $this->actions->stop($action);

        return response()->noContent();
    }

    public function decline(DesktopAction $action): Response
    {
        $this->actions->decline($action);

        return response()->noContent();
    }
}
