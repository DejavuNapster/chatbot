<?php

namespace App\Ai\Tools;

use App\Files\FolderBrowser;
use App\Files\PathNotAllowed;
use App\Files\TurnFiles;
use App\Models\Folder;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ListFolder implements Tool
{
    use DescribesFiles;

    public function __construct(private readonly FolderBrowser $browser, private readonly TurnFiles $turn) {}

    public function name(): string
    {
        return 'lihat_folder';
    }

    public function description(): string
    {
        return 'Lihat isi satu folder: nama, ukuran, dan tanggal file di dalamnya.';
    }

    public function schema(JsonSchema $schema): array
    {
        return ['jalur' => $schema->string()->description('Jalur folder, misalnya Unduhan/2025')->required()];
    }

    public function handle(Request $request): string
    {
        $path = trim((string) ($request['jalur'] ?? ''), " \n./\\");

        if ($path === '') {
            $this->turn->touch();

            return "Folder yang bisa diakses:\n".$this->turn->folders()->map(fn (Folder $folder): string => "- {$folder->name}/")->implode("\n");
        }

        try {
            $folder = $this->turn->open((string) $request['jalur']);
        } catch (PathNotAllowed $exception) {
            return $exception->getMessage();
        }

        if (! $folder->isDirectory()) {
            return $folder->isFile() ? "{$folder->path} adalah file. Baca dengan baca_file." : "Folder {$folder->path} tidak ada.";
        }

        ['entries' => $entries, 'total' => $total, 'types' => $types] = $this->browser->list($this->turn->access, $folder);

        if ($total === 0) {
            return "{$folder->path} kosong.";
        }

        return implode("\n", [
            // Model sering salah menghitung daftar yang panjang, jadi jumlahnya dihitungkan.
            "Isi {$folder->path}: {$total}, yaitu ".implode(', ', array_map(fn (string $type, int $count): string => "{$count} {$type}", array_keys($types), $types)).'.',
            ...array_map($this->line(...), $entries),
            ...count($entries) < $total ? [
                'Hanya '.count($entries).' yang ditampilkan. Cari yang lain dengan cari_file, atau pakai tanda * saat mengajukan perubahan.',
            ] : [],
        ]);
    }
}
