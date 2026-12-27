<?php

namespace App\Backup;

use App\Chat\ConversationActivity;
use App\Models\Upload;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Mengganti data yang sekarang dengan isi cadangan, atau dengan data sebelum pemulihan terakhir.
 */
class Restorer
{
    public function __construct(
        private readonly BackupFolder $folders,
        private readonly BackupDatabase $database,
        private readonly BackupLock $lock,
        private readonly ConversationActivity $activity,
    ) {}

    /**
     * @param  string  $id  nomor folder yang sudah disiapkan BackupOpener
     *
     * @throws BackupProblem
     */
    public function restore(string $id): void
    {
        $this->lock->during(function () use ($id): void {
            $folder = $this->folders->find($id) ?? throw new BackupProblem('Hasil pemeriksaannya sudah tidak ada. Buka lagi file cadangannya.');
            $this->ensureIdle();
            $current = $this->folders->create();

            // Data yang sekarang harus sudah aman di tempatnya sebelum ada yang diganti.
            try {
                $this->folders->fillWithCurrent($current);
                $older = $this->folders->keepAsPrevious($current);
            } catch (Throwable $exception) {
                $this->folders->delete($current);

                throw $exception;
            }

            try {
                $this->replaceWith($folder);
            } catch (Throwable $exception) {
                $this->folders->putBack($older);

                throw $exception;
            }

            foreach (array_filter([$older, $id]) as $done) {
                $this->folders->delete($done);
            }
        });
    }

    /**
     * @throws BackupProblem
     */
    public function revert(): void
    {
        $this->lock->during(function (): void {
            $previous = $this->folders->previous() ?? throw new BackupProblem('Data sebelumnya sudah tidak ada.');
            $this->ensureIdle();

            // Aplikasinya bisa sudah diperbarui sejak data itu disimpan.
            $this->database->on($previous.'/'.BackupFolder::DATABASE, fn (Connection $database) => $this->database->upgrade($database));
            $this->replaceWith($previous);
            $this->folders->forgetPrevious();
        });
    }

    public function forgetPrevious(): void
    {
        $this->lock->during(fn () => $this->folders->forgetPrevious());
    }

    private function ensureIdle(): void
    {
        if ($this->activity->isAnyBusy()) {
            throw new BackupProblem('Masih ada jawaban, perintah, atau alat yang berjalan. Tunggu sampai selesai atau hentikan dulu.');
        }
    }

    private function replaceWith(string $folder): void
    {
        $disk = Storage::disk(Upload::DISK);
        $before = Upload::query()->pluck('path');
        $added = [];

        try {
            foreach (File::files($folder.'/uploads') as $file) {
                $path = 'uploads/'.$file->getFilename();

                if (! $disk->exists($path)) {
                    $disk->makeDirectory('uploads');
                    $added[] = $path;
                    $this->folders->link($file->getPathname(), $disk->path($path));
                }
            }

            BackupTables::replaceWith($folder.'/'.BackupFolder::DATABASE);
        } catch (Throwable $exception) {
            $disk->delete($added);

            throw $exception;
        }

        $disk->delete($before->diff(Upload::query()->pluck('path'))->values()->all());
    }
}
