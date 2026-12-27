<?php

namespace App\Backup;

use Illuminate\Database\Connection;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\File;
use SensitiveParameter;
use Throwable;
use ZipArchive;

/**
 * Membuat file cadangan yang terkunci dari data yang sekarang.
 */
class BackupMaker
{
    public const FILE = 'cadangan.chatbot';

    public function __construct(
        private readonly BackupFolder $folders,
        private readonly BackupDatabase $database,
        private readonly BackupLock $lock,
        private readonly Encrypter $encrypter,
    ) {}

    /**
     * @return string nomor folder yang berisi filenya
     *
     * @throws BackupProblem
     */
    public function make(#[SensitiveParameter] string $password): string
    {
        return $this->lock->during(function () use ($password): string {
            $id = $this->folders->create();

            try {
                $this->fill($this->folders->path($id), $id, BackupKey::fresh($password));
            } catch (Throwable $exception) {
                $this->folders->delete($id);

                throw $exception;
            }

            return $id;
        });
    }

    private function fill(string $folder, string $id, BackupKey $key): void
    {
        $this->folders->fillWithCurrent($id);
        $data = $folder.'/'.BackupFolder::DATABASE;
        $this->database->on($data, fn (Connection $database) => $this->prepare($database, $key));

        $this->pack($folder, $folder.'/isi.zip');
        BackupFile::lock($folder.'/isi.zip', $folder.'/'.self::FILE, $key);
        File::delete([$folder.'/isi.zip', $data]);
        File::deleteDirectory($folder.'/uploads');

        if (filesize($folder.'/'.self::FILE) > (int) config('chat.backup.max_kilobytes') * 1024) {
            throw new BackupProblem('Cadangannya terlalu besar untuk dipulihkan nanti. Hapus file yang tidak perlu di halaman File, lalu coba lagi.');
        }
    }

    private function prepare(Connection $database, BackupKey $key): void
    {
        foreach (array_diff(BackupTables::LEFT_OUT, ['migrations']) as $table) {
            $database->table($table)->delete();
        }

        // Alamat folder pengguna di PC ini, yang di PC lain hanya menyesatkan.
        $database->table('file_plan_items')->update(['undo' => null]);
        BackupTables::changeLock($database, $this->encrypter, $key->secrets);
        // SQLite menyisakan isi yang sudah dihapus di dalam filenya sampai disusun ulang.
        $database->statement('VACUUM');
    }

    private function pack(string $folder, string $target): void
    {
        $zip = new ZipArchive;
        $isSaved = $zip->open($target, ZipArchive::CREATE | ZipArchive::EXCL) === true
            && $zip->addFromString('isi.json', (string) json_encode(['version' => config('app.version'), 'made_at' => now()->toIso8601String()]))
            && $zip->addFile($folder.'/'.BackupFolder::DATABASE, BackupFolder::DATABASE);

        foreach (File::files($folder.'/uploads') as $file) {
            // Selain teks, isinya sudah mampat. Memampatkannya lagi hanya menambah waktu.
            $method = in_array($file->getExtension(), ['txt', 'md', 'csv'], true) ? ZipArchive::CM_DEFLATE : ZipArchive::CM_STORE;
            $name = 'uploads/'.$file->getFilename();
            $isSaved = $isSaved && $zip->addFile($file->getPathname(), $name) && $zip->setCompressionName($name, $method);
        }

        if (! $isSaved || ! @$zip->close()) {
            throw BackupProblem::notSaved();
        }
    }
}
