<?php

namespace App\Ai\Tools;

use App\Files\TextChange;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Tools\Request;

class WriteFile extends ProposalTool
{
    public function name(): string
    {
        return 'tulis_file';
    }

    public function description(): string
    {
        return 'Buat file teks baru, ganti seluruh isinya, atau tambahkan teks di akhirnya. Untuk memperbarui sebagian isi yang sudah ada, pakai ubah_file. Pengguna menyetujuinya sebelum ditulis.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'jalur' => $schema->string()->description('Jalur file, misalnya Dokumen/catatan.md')->required(),
            'isi' => $schema->string()->description('Teks lengkap yang ditulis')->required(),
            'tambahkan' => $schema->boolean()->description('Isi true untuk menambahkan di akhir file yang sudah ada'),
        ];
    }

    protected function arrange(Request $request): array
    {
        return (new TextChange($this->turn))->write((string) ($request['jalur'] ?? ''), (string) ($request['isi'] ?? ''), $request->boolean('tambahkan'));
    }
}
