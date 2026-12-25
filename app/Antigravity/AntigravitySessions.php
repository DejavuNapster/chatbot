<?php

namespace App\Antigravity;

use Closure;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sesi yang dibuat aplikasi ini di Antigravity. Antigravity menyimpan setiap sesi, padahal riwayatnya sudah ada di aplikasi,
 * jadi sesinya dihapus begitu jawabannya selesai.
 */
class AntigravitySessions
{
    private const MARK = 'sesi-';

    private const TURN = 'jawaban-';

    /**
     * @param  string  $folder  folder aplikasi ini, tempat sesi yang belum dihapus dicatat
     * @param  string  $dataFolder  folder data milik Antigravity
     * @param  Closure(string): bool  $delete  hapus satu sesi lewat perintah resminya, dan benar kalau sesinya sudah tidak ada
     */
    public function __construct(private readonly string $folder, private readonly string $dataFolder, private readonly Closure $delete) {}

    /**
     * Tandai bahwa sebuah sesi akan dipakai, sampai tandanya ditutup.
     *
     * @return resource
     */
    public function join(): mixed
    {
        $this->whenIdle(fn () => null);

        $lock = $this->lock();
        flock($lock, LOCK_SH);

        return $lock;
    }

    /** Folder untuk log dan titipan hasil alat satu jawaban. Hanya dibuat setelah join(). */
    public function turnFolder(): string
    {
        $folder = $this->folder.DIRECTORY_SEPARATOR.self::TURN.Str::uuid();
        File::ensureDirectoryExists($folder);

        return $folder;
    }

    /**
     * Jalankan sesuatu selagi tidak ada sesi yang dipakai. Sisa dari proses yang mati mendadak dihapus dulu.
     *
     * @template T
     *
     * @param  Closure(): T  $action
     * @param  float  $patience  lamanya menunggu giliran, dalam detik
     * @return T|null kosong kalau ada sesi yang sedang dipakai
     */
    public function whenIdle(Closure $action, float $patience = 0): mixed
    {
        $lock = $this->lock();
        $until = microtime(true) + $patience;

        try {
            while (! flock($lock, LOCK_EX | LOCK_NB)) {
                if (microtime(true) >= $until) {
                    return null;
                }

                usleep(100_000);
            }

            foreach (File::glob($this->folder.'/'.self::MARK.'*') as $mark) {
                $this->remove(Str::after(basename($mark), self::MARK));
            }

            foreach (File::glob($this->folder.'/'.self::TURN.'*') as $folder) {
                File::deleteDirectory($folder);
            }

            return $action();
        } finally {
            fclose($lock);
        }
    }

    public function remember(string $id): void
    {
        if (Str::isUuid($id)) {
            File::put($this->mark($id), '');
        }
    }

    /**
     * Kalau gagal, catatannya tetap ada, jadi dicoba lagi sebelum sesi berikutnya.
     */
    public function remove(string $id): void
    {
        if (! Str::isUuid($id)) {
            return;
        }

        try {
            // Perintah resminya meninggalkan salinan isi percakapan di folder ini.
            $copy = $this->dataFolder.DIRECTORY_SEPARATOR.'brain'.DIRECTORY_SEPARATOR.$id;

            if (($this->delete)($id) && (! is_dir($copy) || File::deleteDirectory($copy))) {
                File::delete($this->mark($id));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function mark(string $id): string
    {
        return $this->folder.DIRECTORY_SEPARATOR.self::MARK.$id;
    }

    /**
     * @return resource
     */
    private function lock(): mixed
    {
        return fopen($this->folder.DIRECTORY_SEPARATOR.'pemakaian.lock', 'c');
    }
}
