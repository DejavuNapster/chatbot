<?php

namespace App\Ai\Tools;

use App\Files\PlanBuilder;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

class ProposeChanges extends ProposalTool
{
    public function name(): string
    {
        return 'ajukan_perubahan';
    }

    public function description(): string
    {
        return 'Ajukan perubahan file dan folder sebagai satu rencana lengkap: pindah, ganti nama, salin, hapus, atau buat folder. '
            .'Pengguna melihat dan menyetujuinya sebelum dijalankan. Folder tujuan yang belum ada dibuat otomatis.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'langkah' => $schema->array()->items($schema->object([
                'aksi' => $schema->string()->enum(['pindah', 'salin', 'hapus', 'buat_folder'])->description('Mengganti nama juga memakai pindah')->required(),
                'dari' => $schema->string()->description('Jalur asal. Boleh memakai * untuk banyak file sekaligus, misalnya Unduhan/*.pdf'),
                'ke' => $schema->string()->description('Jalur tujuan. Akhiri dengan / kalau tujuannya folder'),
            ]))->description('Semua perubahan, berurutan')->required(),
        ];
    }

    protected function arrange(Request $request): array
    {
        $steps = $request['langkah'] ?? [];

        // Sebagian model mengirim daftarnya sebagai teks JSON, atau satu langkah tanpa daftar.
        $steps = is_string($steps) ? json_decode($steps, true) : $steps;
        $steps = is_array($steps) ? $steps : [];

        return app(PlanBuilder::class, ['turn' => $this->turn])->arrange(isset($steps['aksi']) ? [$steps] : $steps);
    }
}
