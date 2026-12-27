<?php

namespace App\Files;

use Illuminate\Support\Str;

/**
 * Tempat dan file yang tidak pernah boleh dibaca atau diubah model, walaupun berada di dalam folder terdaftar.
 */
class ProtectedPlaces
{
    private const FOLDER_NAMES = ['.git', '.ssh', '.gnupg', '.aws', '$recycle.bin', 'system volume information'];

    private const FILE_NAMES = ['.env', '.env.*', '*.pem', '*.key', '*.pfx', '*.p12', '*.kdbx', 'id_rsa*', 'id_dsa*', 'id_ecdsa*', 'id_ed25519*'];

    /** @var list<string> */
    private readonly array $places;

    /**
     * @param  list<string>|null  $places  kosong berarti tempat penting di PC ini
     */
    public function __construct(?array $places = null)
    {
        $this->places = $places ?? self::onThisComputer();
    }

    public function covers(string $path): bool
    {
        if (array_any($this->places, fn (string $place): bool => WindowsPath::isInside($path, $place))) {
            return true;
        }

        $names = explode('\\', mb_strtolower(WindowsPath::normalize($path)));

        return array_intersect($names, self::FOLDER_NAMES) !== [] || Str::is(self::FILE_NAMES, end($names));
    }

    /**
     * Benar kalau memindahkan atau menghapus folder ini ikut menyentuh tempat terlindungi.
     */
    public function isInside(string $folder): bool
    {
        return array_any($this->places, fn (string $place): bool => WindowsPath::isInside($place, $folder));
    }

    /**
     * @return list<string>
     */
    private static function onThisComputer(): array
    {
        $roaming = getenv('APPDATA');

        return array_values(array_filter([
            getenv('SystemRoot') ?: 'C:\Windows',
            getenv('ProgramFiles') ?: 'C:\Program Files',
            getenv('ProgramFiles(x86)') ?: 'C:\Program Files (x86)',
            getenv('ProgramData') ?: 'C:\ProgramData',
            // AppData berisi kata sandi browser dan data semua aplikasi.
            $roaming ? dirname($roaming) : null,
            // Folder aplikasi ini berisi database, API key, dan kunci enkripsinya.
            base_path(),
            config('chat.data_folder'),
        ]));
    }
}
