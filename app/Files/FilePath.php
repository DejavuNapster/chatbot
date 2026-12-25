<?php

namespace App\Files;

use App\Models\Folder;

/**
 * Satu file atau folder yang sudah lolos pemeriksaan akses. Belum tentu ada.
 */
final readonly class FilePath
{
    /**
     * @param  string  $path  jalur yang dilihat model, misalnya Unduhan/2025/a.pdf
     * @param  string  $real  alamat asli di PC
     * @param  Folder  $folder  folder terdaftar paling dalam yang memuatnya
     */
    public function __construct(public string $path, public string $real, public Folder $folder) {}

    public function exists(): bool
    {
        return file_exists($this->real);
    }

    public function isFile(): bool
    {
        return is_file($this->real);
    }

    public function isDirectory(): bool
    {
        return is_dir($this->real);
    }

    /** Folder terdaftar itu sendiri, bukan isinya. */
    public function isRoot(): bool
    {
        return ! str_contains($this->path, '/');
    }

    /** Alamat lain di folder yang sama. */
    public function named(string $name): self
    {
        return new self(dirname($this->path).'/'.$name, dirname($this->real).'\\'.$name, $this->folder);
    }

    public function name(): string
    {
        return basename($this->path);
    }

    public function extension(): string
    {
        return mb_strtolower(pathinfo($this->path, PATHINFO_EXTENSION));
    }

    public function parent(): string
    {
        return dirname($this->path);
    }
}
