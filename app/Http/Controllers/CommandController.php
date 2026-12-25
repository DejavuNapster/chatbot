<?php

namespace App\Http\Controllers;

use App\Models\Command;
use App\Models\Setting;
use App\Pc\CommandRunner;
use App\Pc\CommandStore;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class CommandController extends Controller
{
    public function __construct(private readonly CommandStore $commands) {}

    /** Baru menjawab setelah perintahnya berakhir. Selama itu, halaman mengambil hasilnya secara berkala. */
    public function run(Command $command, CommandRunner $runner): Response
    {
        if (! Setting::commandAccess()->allows($command->is_local)) {
            throw ValidationException::withMessages(['command' => 'Perintah PowerShell untuk model ini sedang dimatikan di halaman Folder dan PC.']);
        }

        $this->finishEvenIfClosed();

        if (! $runner->run($command)) {
            throw ValidationException::withMessages(['command' => 'Masih ada perintah lain yang berjalan. Tunggu sampai selesai, atau hentikan dulu.']);
        }

        return response()->noContent();
    }

    public function stop(Command $command): Response
    {
        $this->commands->requestStop($command);

        return response()->noContent();
    }

    public function decline(Command $command): Response
    {
        $this->commands->decline($command);

        return response()->noContent();
    }

    public function share(Request $request, Command $command): Response
    {
        $this->commands->share($command, $request->validate(['share' => ['required', 'boolean']])['share']);

        return response()->noContent();
    }
}
