<?php

namespace App\Http\Controllers;

use App\Mcp\ToolCatalog;
use App\Models\ServerTool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ServerToolController extends Controller
{
    public function update(Request $request, ServerTool $tool, ToolCatalog $catalog): RedirectResponse
    {
        $changes = $request->validate(['is_active' => ['sometimes', 'boolean'], 'runs_directly' => ['sometimes', 'boolean']]);

        if (($changes['is_active'] ?? false) && ! $tool->is_active && $catalog->room() === 0) {
            return back()->with('problem', 'Sudah '.config('chat.tools.max_active').' alat menyala. Matikan yang tidak dipakai dulu.');
        }

        $tool->update($changes);

        return back();
    }
}
