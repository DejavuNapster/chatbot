<?php

namespace App\Panel;

use App\Models\Upload;
use Illuminate\Support\Facades\DB;

class StorageUse
{
    /**
     * @return array{uploads: int, database: int}
     */
    public function bytes(): array
    {
        $database = (string) DB::connection()->getConfig('database');

        // SQLite menyimpan perubahan terbaru di berkas -wal.
        $files = array_filter([$database, "{$database}-wal"], is_file(...));

        return ['uploads' => (int) Upload::query()->sum('size'), 'database' => (int) array_sum(array_map(filesize(...), $files))];
    }
}
