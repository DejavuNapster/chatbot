<?php

namespace Tests\Concerns;

use App\Files\ProtectedPlaces;
use App\Files\RecycleBin;
use App\Models\Folder;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;

/**
 * Folder sungguhan di tempat sementara Windows, karena aturan aksesnya bergantung pada disk.
 */
trait UsesFolders
{
    private string $disk;

    #[Before]
    protected function prepareDisk(): void
    {
        $this->disk = realpath(sys_get_temp_dir()).'\\chatbot-tes-'.bin2hex(random_bytes(6));
        mkdir($this->disk.'\\terlindungi', recursive: true);

        // Folder sementara berada di AppData, yang biasanya terlindungi.
        $this->afterApplicationCreated(function (): void {
            $this->app->instance(ProtectedPlaces::class, new ProtectedPlaces([$this->disk.'\\terlindungi']));
            $this->app->instance(RecycleBin::class, new FakeRecycleBin($this->disk.'\\sampah'));
        });
    }

    #[After]
    protected function cleanDisk(): void
    {
        // Tautan dilepas dulu supaya isi yang ditunjuknya tidak ikut terhapus.
        foreach (glob($this->disk.'\\*\\tautan*') ?: [] as $link) {
            @rmdir($link);
        }

        (new Filesystem)->deleteDirectory($this->disk);
    }

    /**
     * Daftarkan folder dan isi dengan file. Nama yang diakhiri / menjadi folder kosong.
     *
     * @param  array<string, string>  $files
     * @param  array<string, mixed>  $attributes
     */
    protected function folder(string $name, array $files = [], array $attributes = []): Folder
    {
        $path = $this->disk.'\\'.$name;

        foreach (['' => null, ...$files] as $file => $content) {
            $target = rtrim($path.'\\'.str_replace('/', '\\', $file), '\\');

            File::ensureDirectoryExists($content === null || str_ends_with($file, '/') ? $target : dirname($target));

            if ($content !== null && ! str_ends_with($file, '/')) {
                file_put_contents($target, $content);
            }
        }

        return Folder::factory()->create(['name' => $name, 'path' => $path, 'can_write' => true, ...$attributes]);
    }

    /**
     * Semua file di dalam sebuah folder beserta isinya.
     *
     * @return array<string, string>
     */
    protected function files(string $name): array
    {
        $files = [];

        foreach (File::allFiles($this->disk.'\\'.$name, hidden: true) as $file) {
            $files[str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
        }

        ksort($files);

        return $files;
    }

    protected function link(string $from, string $to): void
    {
        exec('cmd /c mklink /J '.escapeshellarg($this->disk.'\\'.$from).' '.escapeshellarg($this->disk.'\\'.$to));
    }
}
