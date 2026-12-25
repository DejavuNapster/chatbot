<?php

namespace App\Ai\Tools;

use App\Files\TextChange;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

class EditFile extends ProposalTool
{
    public function name(): string
    {
        return 'ubah_file';
    }

    public function description(): string
    {
        return 'Perbarui, koreksi, atau hapus satu bagian dari isi file teks. Baca filenya dulu. Pengguna menyetujuinya sebelum diubah.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'jalur' => $schema->string()->description('Jalur file, misalnya Dokumen/catatan.md')->required(),
            'teks_lama' => $schema->string()->description('Bagian yang diganti, persis seperti di dalam file')->required(),
            'teks_baru' => $schema->string()->description('Penggantinya')->required(),
        ];
    }

    protected function arrange(Request $request): array
    {
        return (new TextChange($this->turn))->replace((string) ($request['jalur'] ?? ''), (string) ($request['teks_lama'] ?? ''), (string) ($request['teks_baru'] ?? ''));
    }
}
