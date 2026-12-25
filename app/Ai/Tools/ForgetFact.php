<?php

namespace App\Ai\Tools;

use App\Memory\MemoryStore;
use App\Memory\TurnMemory;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ForgetFact implements Tool
{
    public function __construct(private readonly MemoryStore $store, private readonly TurnMemory $turn) {}

    public function name(): string
    {
        return 'lupakan_ingatan';
    }

    public function description(): string
    {
        return 'Usulkan menghapus satu ingatan. Pakai hanya kalau pengguna sendiri meminta sesuatu dilupakan.';
    }

    public function schema(JsonSchema $schema): array
    {
        return ['nomor' => $schema->integer()->description('Nomor ingatan')->required()];
    }

    public function handle(Request $request): string
    {
        $number = (int) ($request['nomor'] ?? 0);
        $memory = $this->turn->memories()->find($number);

        if ($memory === null) {
            return "Ingatan nomor {$number} tidak ada.";
        }

        if (! $this->turn->countChange()) {
            return 'Terlalu banyak perubahan ingatan dalam satu jawaban. Tidak diusulkan.';
        }

        $this->store->proposeForgetting($this->turn->conversationId, $memory);

        return 'Diusulkan, tetapi belum dihapus. Beri tahu pengguna untuk menekan tombol Lupakan di bawah jawaban.';
    }
}
