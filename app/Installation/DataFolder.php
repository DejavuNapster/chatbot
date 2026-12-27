<?php

namespace App\Installation;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Data aplikasi hasil pemasangan. Letaknya di luar folder program, supaya memasang versi baru tidak menyentuhnya.
 */
class DataFolder
{
    private const FOLDERS = ['cadangan', 'storage/app/private', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs'];

    private const MAX_BACKUPS = 5;

    public function __construct(private readonly Migrator $migrator) {}

    /**
     * Siapkan folder datanya sebelum server menyala. Aman dijalankan berulang kali.
     *
     * @throws PreparationFailed
     */
    public function prepare(string $folder, string $timezone): void
    {
        foreach (self::FOLDERS as $name) {
            File::ensureDirectoryExists("{$folder}/{$name}");
        }

        $database = (string) DB::connection()->getDatabaseName();
        $isNew = ! is_file($database) || filesize($database) === 0;

        if (! is_file("{$folder}/.env")) {
            // Kunci baru membuat semua API key yang tersimpan tidak bisa dibuka lagi.
            throw_unless($isNew, PreparationFailed::class, "File .env di folder data hilang, sedangkan databasenya masih ada. Kembalikan file itu ke {$folder}, lalu coba lagi.");

            $this->writeSettings("{$folder}/.env", $timezone);
        }

        if ($isNew) {
            File::put($database, '');
        }

        $this->update($database, $isNew ? null : "{$folder}/cadangan");
    }

    /**
     * @param  ?string  $backups  kosong berarti belum ada data yang perlu dicadangkan
     */
    private function update(string $database, ?string $backups): void
    {
        $paths = [database_path('migrations'), ...$this->migrator->paths()];
        $known = array_keys($this->migrator->getMigrationFiles($paths));
        $ran = $this->migrator->repositoryExists() ? $this->migrator->getRepository()->getRan() : [];

        if (array_diff($ran, $known) !== []) {
            throw new PreparationFailed('Data Anda dibuat oleh versi Chatbot yang lebih baru. Pasang versi terbaru, lalu coba lagi.');
        }

        if (array_diff($known, $ran) === []) {
            return;
        }

        $backup = $backups === null ? null : $this->backUp($backups);

        try {
            if (! $this->migrator->repositoryExists()) {
                $this->migrator->getRepository()->createRepository();
            }

            $this->migrator->run($paths);
        } catch (Throwable $exception) {
            report($exception);
            DB::purge();
            // Sisa catatan sementara SQLite dari database yang gagal tidak boleh tercampur dengan salinannya.
            File::delete(["{$database}-wal", "{$database}-shm", "{$database}-journal"]);
            $backup === null ? File::put($database, '') : File::copy($backup, $database);

            throw new PreparationFailed('Database gagal diperbarui. Data Anda dikembalikan seperti semula.', previous: $exception);
        }
    }

    private function backUp(string $folder): string
    {
        $file = $folder.'/database-'.now()->format('Y-m-d-His').'.sqlite';
        File::delete($file);
        DB::statement('VACUUM INTO ?', [$file]);

        $files = File::glob("{$folder}/database-*.sqlite");
        sort($files);
        File::delete(array_slice($files, 0, -self::MAX_BACKUPS));

        return $file;
    }

    private function writeSettings(string $file, string $timezone): void
    {
        $settings = [
            'APP_NAME' => 'Chatbot',
            'APP_ENV' => 'production',
            'APP_KEY' => 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher'))),
            'APP_DEBUG' => 'false',
            'APP_URL' => 'http://localhost',
            'APP_TIMEZONE' => in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'UTC',
            'LOG_CHANNEL' => 'daily',
            'DB_CONNECTION' => 'sqlite',
            'SESSION_DRIVER' => 'database',
            'SESSION_LIFETIME' => '43200',
            // Browser memakai cookie yang sama untuk semua port, dan jalankan.bat juga berjalan di localhost.
            'SESSION_COOKIE' => 'chatbot-terpasang',
            'CACHE_STORE' => 'database',
            'QUEUE_CONNECTION' => 'database',
            'MAIL_MAILER' => 'log',
        ];

        // Ditulis utuh dulu, supaya PC yang mati di tengahnya tidak meninggalkan kunci yang terpotong.
        File::replace($file, implode("\n", array_map(fn (string $name, string $value): string => "{$name}={$value}", array_keys($settings), $settings))."\n");
    }
}
