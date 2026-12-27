<?php

namespace App\Mcp;

use App\Models\ServerTool;
use App\Models\ToolServer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Mcp\Client\Primitives\Tool;

/**
 * Mencatat alat yang ditawarkan sebuah server. Obrolan membaca catatan ini, jadi server yang bermasalah tidak mengganggunya.
 */
class ToolCatalog
{
    private const ALIAS_LENGTH = 50;

    /**
     * Jalankan servernya, ambil daftar alatnya, lalu tutup lagi.
     *
     * @return bool salah kalau gagal, dan alasannya ada di server itu. Juga salah kalau servernya sudah diubah atau dihapus
     */
    public function refresh(ToolServer $server): bool
    {
        $connection = new ServerConnection($server);

        try {
            $tools = $connection->tools();
        } catch (ServerFailed $exception) {
            if ($this->isUnchanged($server)) {
                $server->update(['problem' => $exception->getMessage()]);
            }

            return false;
        } finally {
            $connection->close();
        }

        return DB::transaction(function () use ($server, $tools): bool {
            if (! $this->isUnchanged($server)) {
                return false;
            }

            $isFirst = $server->tools()->doesntExist();
            $server->tools()->whereNotIn('name', array_map(fn (Tool $tool): string => $tool->name, $tools))->delete();

            foreach ($tools as $tool) {
                $this->record($server, $tool, $isFirst);
            }

            return $server->update(['connected_at' => now(), 'problem' => null]);
        });
    }

    /** Menyambung bisa lama. Yang disetujui pengguna adalah isi saat tombolnya ditekan, bukan yang diubahnya sesudah itu. */
    private function isUnchanged(ToolServer $server): bool
    {
        return ToolServer::query()->find($server->id)?->only(ToolServer::CONNECTION) === $server->only(ToolServer::CONNECTION);
    }

    /** Berapa alat lagi yang boleh dinyalakan. Keterangan semua alat yang menyala ikut di setiap pesan. */
    public function room(): int
    {
        return max(0, (int) config('chat.tools.max_active') - ServerTool::query()->where('is_active', true)->count());
    }

    private function record(ToolServer $server, Tool $tool, bool $isFirst): void
    {
        $record = $server->tools()->firstOrNew(['name' => $tool->name]);

        if (! $record->exists) {
            $record->fill(['alias' => $this->alias($server, $tool->name), 'is_active' => $isFirst && $this->room() > 0]);
        }

        $record->fill([
            'title' => $tool->title,
            'description' => $tool->description ?? $tool->title ?? $tool->name,
            'input_schema' => $tool->inputSchema,
            'annotations' => $tool->annotations,
        ]);

        // Yang dipercaya pengguna adalah alat yang lama. Server tidak boleh menggantinya diam-diam.
        if ($record->isDirty(['description', 'input_schema', 'annotations'])) {
            $record->runs_directly = false;
        }

        $record->save();
    }

    /** Penyedia hanya menerima huruf, angka, dan garis bawah. Dua garis bawah membedakannya dari alat aplikasi ini. */
    private function alias(ToolServer $server, string $name): string
    {
        $clean = fn (string $text): string => trim(preg_replace('/[^a-z0-9]+/i', '_', Str::ascii($text)), '_');
        $base = Str::limit(strtolower($clean($server->name)) ?: 'server', 20, '').'__'.($clean($name) ?: 'alat');
        $alias = substr($base, 0, self::ALIAS_LENGTH);

        for ($number = 2; ServerTool::query()->where('alias', $alias)->exists(); $number++) {
            $alias = substr($base, 0, self::ALIAS_LENGTH - strlen("_{$number}"))."_{$number}";
        }

        return $alias;
    }
}
