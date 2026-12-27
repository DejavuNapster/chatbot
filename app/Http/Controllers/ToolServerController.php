<?php

namespace App\Http\Controllers;

use App\Http\Requests\ToolServerRequest;
use App\Mcp\ServerImport;
use App\Mcp\ServerRules;
use App\Mcp\ToolCatalog;
use App\Models\ServerTool;
use App\Models\ToolServer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ToolServerController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Tools', [
            'servers' => ToolServer::query()->with('tools')->orderBy('id')->get()->map($this->summary(...)),
            'limit' => config('chat.tools.max_active'),
        ]);
    }

    public function store(ToolServerRequest $request): RedirectResponse
    {
        ToolServer::query()->create($request->details());

        return back()->with('notice', 'Server disimpan dan belum dijalankan.');
    }

    /** Semua server yang sah disimpan tanpa dijalankan. Yang tidak sah disebutkan alasannya. */
    public function import(Request $request): RedirectResponse
    {
        $json = $request->validate(
            ['json' => ['required', 'string', 'max:200000']],
            ['json.required' => 'Tempel isi JSON-nya dulu.', 'json.max' => 'JSON ini terlalu panjang.'],
        )['json'];
        $servers = ServerImport::parse($json) ?? throw ValidationException::withMessages(['json' => 'JSON ini tidak bisa dibaca. Periksa koma dan tanda kurungnya.']);

        if ($servers === []) {
            throw ValidationException::withMessages(['json' => 'Tidak ada server di JSON ini.']);
        }

        $saved = 0;
        $problems = [];

        foreach ($servers as $name => $details) {
            $validator = is_array($details) ? Validator::make($details, ServerRules::for(null), ServerRules::messages()) : null;

            if ($validator === null || $validator->fails()) {
                $problems[] = "{$name}: ".($validator?->errors()->first() ?? $details);

                continue;
            }

            ToolServer::query()->create(ServerRules::details($validator->validated()));
            $saved++;
        }

        return back()->with([
            ...$saved > 0 ? ['notice' => "{$saved} server ditambahkan. Periksa perintahnya, lalu jalankan satu per satu."] : [],
            ...$problems === [] ? [] : ['problem' => implode(' ', $problems)],
        ]);
    }

    public function update(ToolServerRequest $request, ToolServer $server): RedirectResponse
    {
        $server->fill($request->details());

        // Yang disetujui pengguna adalah perintah yang lama.
        if ($server->isDirty(ToolServer::CONNECTION)) {
            $server->fill(['connected_at' => null, 'problem' => null]);
            $server->tools()->update(['runs_directly' => false]);
        }

        $server->save();

        return back();
    }

    /** Menjalankan programnya untuk pertama kali, atau mengambil ulang daftar alatnya. */
    public function connect(ToolServer $server, ToolCatalog $catalog): RedirectResponse
    {
        $this->finishEvenIfClosed();

        // Kalau gagal, alasannya tampil di kartu server itu.
        return $catalog->refresh($server) ? back()->with('notice', "{$server->name} tersambung dengan {$server->tools()->count()} alat.") : back();
    }

    public function destroy(ToolServer $server): RedirectResponse
    {
        $server->delete();

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(ToolServer $server): array
    {
        // Nilai yang tersimpan tidak pernah dikirim ke browser. Isian contoh dari impor bukan rahasia.
        $rows = fn (?array $values): array => array_map(
            fn (string $name, string $value): array => ['name' => $name, 'value' => ToolServer::hasPlaceholder($value) ? $value : null],
            array_keys($values ?? []), array_values($values ?? []),
        );

        return [
            ...$server->only(['id', 'name', 'command', 'args', 'folder', 'url', 'is_active', 'local_only', 'problem']),
            'transport' => $server->transport->value,
            'command_line' => $server->commandLine(),
            'env' => $rows($server->env),
            'headers' => $rows($server->headers),
            'placeholders' => $server->placeholders(),
            'is_connected' => $server->connected_at !== null,
            'tools' => $server->tools->map(fn (ServerTool $tool): array => [
                ...$tool->only(['id', 'name', 'title', 'description', 'is_active', 'runs_directly']),
                'hints' => $tool->hints(),
            ])->all(),
        ];
    }
}
