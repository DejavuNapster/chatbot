<?php

namespace Tests\Concerns;

use App\Files\RecycleBin;

/**
 * Pengganti yang menyimpan file di folder sementara, supaya Recycle Bin pengguna tidak berisi file tes.
 */
class FakeRecycleBin extends RecycleBin
{
    /** Nama file yang ditolak, seperti saat Recycle Bin-nya dimatikan. */
    public ?string $refuses = null;

    public function __construct(private readonly string $folder) {}

    public function recycle(array $requests): array
    {
        $outcomes = [];

        foreach ($requests as ['path' => $path]) {
            if (basename($path) === $this->refuses) {
                $outcomes[$path] = ['bin' => null, 'problem' => 'Recycle Bin dimatikan'];

                continue;
            }

            @mkdir($this->folder);
            $bin = $this->folder.'\\$R'.bin2hex(random_bytes(3)).basename($path);
            rename($path, $bin);
            $outcomes[$path] = ['bin' => $bin, 'problem' => null];
        }

        clearstatcache();

        return $outcomes;
    }
}
