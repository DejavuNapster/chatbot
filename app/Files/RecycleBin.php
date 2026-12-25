<?php

namespace App\Files;

use App\Pc\PowerShell;
use App\Pc\PowerShellFailed;

class RecycleBin
{
    public function __construct(private readonly PowerShell $powerShell) {}

    /**
     * @param  list<array{path: string, size: int}>  $requests
     * @return array<string, array{bin: ?string, problem: ?string}> menurut alamat asal. bin adalah tempat barunya, kalau diketahui
     */
    public function recycle(array $requests): array
    {
        if ($requests === []) {
            return [];
        }

        try {
            $results = array_column($this->powerShell->run('recycle', $requests, timeout: 600)['results'], null, 'path');
        } catch (PowerShellFailed $exception) {
            $results = [];
            $problem = $exception->getMessage();
        }

        clearstatcache();
        $outcomes = [];

        foreach ($requests as ['path' => $path]) {
            // Yang menentukan adalah keadaan di disk, karena skripnya bisa gagal setelah filenya berpindah.
            $outcomes[$path] = file_exists($path)
                ? ['bin' => null, 'problem' => $results[$path]['problem'] ?? $problem ?? 'tidak bisa dipindahkan ke Recycle Bin']
                : ['bin' => $results[$path]['bin'] ?? null, 'problem' => null];
        }

        return $outcomes;
    }

    public function restore(string $bin, string $path): bool
    {
        if (! @rename($bin, $path)) {
            return false;
        }

        // Pasangannya mencatat alamat asal. Kalau tertinggal, Recycle Bin menampilkan file yang sudah tidak ada.
        @unlink(dirname($bin).'\\$I'.substr(basename($bin), 2));

        return true;
    }
}
