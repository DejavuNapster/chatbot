<?php

namespace App\Http\Controllers;

use App\Http\Requests\ToolServerRequest;
use App\Mcp\ServerImport;
use App\Mcp\ServerRules;
use App\Mcp\ToolCatalog;
use App\Models\ToolServer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ToolServerController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Tools', [
            'servers' => ToolServer::summaries(),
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
        $servers = $this->serversIn($request);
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

    /** Isi JSON untuk kartu pasang di obrolan. Tidak ada yang disimpan. */
    public function preview(Request $request): JsonResponse
    {
        $servers = $this->serversIn($request);

        return response()->json(['servers' => array_map(
            fn (int|string $name, array|string $details): array => is_string($details)
                ? ['name' => (string) $name, 'problem' => $details]
                : [...Arr::except($details, 'is_active'), 'problem' => null],
            array_keys($servers), $servers,
        )]);
    }

    /** Simpan dan langsung jalankan server yang disetujui di obrolan. Kalau gagal, tidak ada yang tersisa. */
    public function install(ToolServerRequest $request, ToolCatalog $catalog): JsonResponse
    {
        $this->finishEvenIfClosed();
        $server = ToolServer::query()->create([...$request->details(), 'is_active' => true]);

        if (! $catalog->refresh($server)) {
            $server->delete();

            throw ValidationException::withMessages(['server' => $server->problem ?? 'Server ini berubah selagi dijalankan. Coba lagi.']);
        }

        return response()->json(['name' => $server->name, 'tools' => $server->tools()->count()], 201);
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
     * @return non-empty-array<string, array<string, mixed>|string>
     */
    private function serversIn(Request $request): array
    {
        $json = $request->validate(
            ['json' => ['required', 'string', 'max:200000']],
            ['json.required' => 'Tempel isi JSON-nya dulu.', 'json.max' => 'JSON ini terlalu panjang.'],
        )['json'];
        $servers = ServerImport::parse($json) ?? throw ValidationException::withMessages(['json' => 'JSON ini tidak bisa dibaca. Periksa koma dan tanda kurungnya.']);

        return $servers ?: throw ValidationException::withMessages(['json' => 'Tidak ada server di JSON ini.']);
    }
}
