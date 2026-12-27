<?php

namespace App\Updates;

use App\Backup\BackupLock;
use App\Chat\ConversationActivity;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Mengunduh pemasang versi baru, memastikan isinya utuh, lalu menyerahkannya ke Chatbot.exe.
 */
class Updater
{
    /** Pemasang membutuhkan ruang untuk unduhannya, isinya yang dibuka, dan versi lama yang belum terhapus. */
    private const SPACE_FACTOR = 5;

    /** Sedikit di bawah batas nginx, supaya kegagalannya masih bisa dijelaskan. */
    private const SECONDS = 600;

    public function __construct(
        private readonly SetupFolder $folder,
        private readonly UpdateLock $lock,
        private readonly BackupLock $backupLock,
        private readonly ConversationActivity $activity,
    ) {}

    /**
     * @throws UpdateProblem
     */
    public function install(Release $release): void
    {
        $this->ensureIdle();

        $this->lock->during(function () use ($release): bool {
            if (! $this->folder->holds($release)) {
                $this->download($release);
            }

            // Mengunduh bisa lama, jadi pengguna mungkin sudah memulai pekerjaan lain.
            $this->ensureIdle();

            return $this->backupLock->during(function () use ($release): bool {
                $this->folder->request($release);

                return true;
            }, waits: false) ?? throw new UpdateProblem('Cadangan sedang dibuat atau dipulihkan. Tunggu sampai selesai, lalu coba lagi.');
        }, waits: false) ?? throw new UpdateProblem('Pembaruan ini sedang diunduh. Tunggu sampai selesai.');
    }

    /**
     * @throws UpdateProblem
     */
    private function download(Release $release): void
    {
        $file = $this->folder->partial();

        if (disk_free_space(dirname($file)) < $release->size * self::SPACE_FACTOR) {
            throw new UpdateProblem('Ruang disk tidak cukup untuk memasang versi baru.');
        }

        try {
            $response = Http::withUserAgent('Chatbot')->connectTimeout(10)->timeout(self::SECONDS)
                // GitHub mengalihkan unduhan ke server berkasnya. Isinya tetap diperiksa dengan SHA-256.
                ->withOptions(['allow_redirects' => ['max' => 3, 'protocols' => ['https']]])
                ->sink($file)->get($release->url);
        } catch (ConnectionException) {
            $this->folder->discard();

            throw new UpdateProblem('Unduhan terputus. Periksa sambungan internetnya, lalu coba lagi.');
        }

        // Berkasnya baru bisa dipindahkan atau dihapus setelah alirannya ditutup.
        $response->close();

        if ($response->status() !== 200) {
            $this->folder->discard();

            throw new UpdateProblem("Unduhan gagal (kode {$response->status()}). Coba lagi nanti.");
        }

        if (! $this->folder->accept($release)) {
            throw new UpdateProblem('File yang diunduh tidak cocok dengan catatan rilisnya, jadi dibuang. Coba lagi.');
        }
    }

    /**
     * @throws UpdateProblem
     */
    private function ensureIdle(): void
    {
        if ($this->activity->isAnyBusy()) {
            throw new UpdateProblem('Masih ada percakapan yang bekerja. Tunggu sampai selesai, lalu coba lagi.');
        }
    }
}
