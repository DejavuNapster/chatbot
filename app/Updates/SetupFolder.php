<?php

namespace App\Updates;

use Illuminate\Support\Facades\File;

/**
 * Tempat pemasang versi baru di folder data. Chatbot.exe mengawasi berkas permintaannya, lalu menjalankan pemasang yang disebut di sana.
 */
class SetupFolder
{
    /** Kedua nama ini juga ditulis di installer\Chatbot.cs. */
    private const FOLDER = 'pembaruan';

    private const REQUEST = 'pasang.txt';

    private const PARTIAL = 'unduhan.part';

    public static function fileName(string $version): string
    {
        return "Chatbot-Setup-{$version}.exe";
    }

    /** Alamat untuk unduhan yang belum selesai. */
    public function partial(): string
    {
        File::ensureDirectoryExists($this->path());

        return $this->path(self::PARTIAL);
    }

    public function received(): int
    {
        clearstatcache();
        $file = $this->path(self::PARTIAL);

        return is_file($file) ? (int) filesize($file) : 0;
    }

    public function holds(Release $release): bool
    {
        return $this->matches($this->path(self::fileName($release->version)), $release);
    }

    /** @return bool salah kalau isi unduhannya bukan pemasang versi ini, dan unduhannya sudah dibuang */
    public function accept(Release $release): bool
    {
        $partial = $this->path(self::PARTIAL);

        if (! $this->matches($partial, $release)) {
            $this->discard();

            return false;
        }

        return File::move($partial, $this->path(self::fileName($release->version)));
    }

    public function discard(): void
    {
        File::delete($this->path(self::PARTIAL));
    }

    /** Setelah ini, Chatbot.exe menutup aplikasi dan menjalankan pemasangnya. */
    public function request(Release $release): void
    {
        File::replace($this->path(self::REQUEST), self::fileName($release->version));
    }

    /** Buang sisa unduhan, permintaan lama, dan pemasang yang versinya sudah terpasang. */
    public function cleanUp(): void
    {
        File::delete([$this->path(self::REQUEST), $this->path(self::PARTIAL)]);

        foreach (File::glob($this->path(self::fileName('*'))) as $file) {
            if (preg_match('/-(\d+\.\d+\.\d+)\.exe$/D', $file, $name) !== 1 || version_compare($name[1], config('app.version'), '<=')) {
                File::delete($file);
            }
        }
    }

    private function matches(string $file, Release $release): bool
    {
        clearstatcache();

        return is_file($file) && filesize($file) === $release->size && hash_equals($release->sha256, (string) hash_file('sha256', $file));
    }

    private function path(string $name = ''): string
    {
        return rtrim(config('chat.data_folder').'/'.self::FOLDER.'/'.$name, '/');
    }
}
