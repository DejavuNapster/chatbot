<?php

namespace App\Http\Controllers;

use App\Mcp\ToolUseRunner;
use App\Mcp\ToolUseStore;
use App\Models\ServerTool;
use App\Models\ToolUse;
use App\Pc\CommandStatus;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class ToolUseController extends Controller
{
    public function __construct(private readonly ToolUseStore $uses) {}

    /** Baru menjawab setelah alatnya selesai. */
    public function run(ToolUse $use, ToolUseRunner $runner): Response
    {
        if ($use->status === CommandStatus::Pending && ServerTool::query()->offeredTo($use->is_local)->whereKey($use->server_tool_id)->doesntExist()) {
            throw ValidationException::withMessages(['tool' => 'Alat ini sudah dimatikan atau servernya berubah. Periksa di halaman Alat.']);
        }

        $this->finishEvenIfClosed();
        $runner->run($use);

        return response()->noContent();
    }

    public function stop(ToolUse $use): Response
    {
        $this->uses->stop($use);

        return response()->noContent();
    }

    public function decline(ToolUse $use): Response
    {
        $this->uses->decline($use);

        return response()->noContent();
    }
}
