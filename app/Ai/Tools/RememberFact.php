<?php

namespace App\Ai\Tools;

use App\Memory\MemoryChangeStatus;
use App\Memory\MemoryStore;
use App\Memory\TurnMemory;
use App\Models\Memory;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class RememberFact implements Tool
{
    public function __construct(private readonly MemoryStore $store, private readonly TurnMemory $turn) {}

    public function name(): string
    {
        return 'simpan_ingatan';
    }

    public function description(): string
    {
        return 'Simpan satu fakta tetap tentang pengguna atau kesukaannya, supaya diingat di percakapan lain. '
            .'Kalau fakta ini memperbarui ingatan yang sudah ada, isi nomor ingatan yang digantikan.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'fakta' => $schema->string()->description('Satu kalimat singkat')->required(),
            'menggantikan' => $schema->integer()->description('Nomor ingatan lama yang digantikan, kalau ada'),
        ];
    }

    public function handle(Request $request): string
    {
        $fact = Str::squish((string) ($request['fakta'] ?? ''));
        $limit = (int) config('chat.memory.max_fact_length');

        if ($fact === '') {
            return 'Tidak disimpan. Faktanya kosong.';
        }

        if (mb_strlen($fact) > $limit) {
            return "Tidak disimpan. Tulis satu kalimat singkat, maksimal {$limit} huruf.";
        }

        if ($this->store->findSame($fact) !== null) {
            return 'Sudah diingat sebelumnya.';
        }

        if ($this->store->wasOffered($this->turn->conversationId, $fact)) {
            return 'Tidak disimpan. Fakta ini sudah pernah diusulkan atau ditolak di percakapan ini. '
                .'Kalau pengguna memang ingin menyimpannya, arahkan ke halaman Ingatan.';
        }

        $number = is_numeric($request['menggantikan'] ?? null) ? (int) $request['menggantikan'] : null;
        $memories = $this->turn->memories();
        $replacing = $number ? $memories->find($number) : null;

        if ($number && $replacing === null) {
            return "Ingatan nomor {$number} tidak ada.";
        }

        if ($number === null && ($similar = $this->store->similar($fact, $memories))->isNotEmpty()) {
            return "Belum disimpan, karena ada ingatan yang mirip:\n"
                .$similar->map(fn (Memory $memory): string => "[{$memory->id}] {$memory->text}")->implode("\n")
                ."\nKalau fakta ini memperbarui salah satunya, panggil lagi dengan nomornya di menggantikan dan tulis fakta lengkapnya. "
                .'Kalau benar-benar fakta baru, panggil lagi dengan menggantikan 0. '
                .'Kalau sudah tercakup atau tidak penting, jangan panggil lagi.';
        }

        if (! $this->turn->countChange()) {
            return 'Terlalu banyak perubahan ingatan dalam satu jawaban. Tidak disimpan.';
        }

        $change = $this->store->save($this->turn->conversationId, $fact, $replacing, confirm: $this->turn->needsConfirmation());

        return match ($change->status) {
            MemoryChangeStatus::Proposed => 'Diusulkan. Ingatan ini baru tersimpan setelah pengguna menekan tombol Simpan di bawah jawaban.',
            MemoryChangeStatus::Full => 'Tidak disimpan karena ingatan penuh. Pengguna bisa merapikannya di halaman Ingatan.',
            default => 'Tersimpan.',
        };
    }
}
