<?php

namespace App\Backup;

use Illuminate\Database\Connection;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Database lain berupa file, misalnya salinan untuk cadangan.
 */
class BackupDatabase
{
    public const CONNECTION = 'backup';

    public function __construct(private readonly Migrator $migrator) {}

    /**
     * @template T
     *
     * @param  callable(Connection): T  $work
     * @return T
     */
    public function on(string $file, callable $work): mixed
    {
        config(['database.connections.'.self::CONNECTION => [...config('database.connections.sqlite'), 'url' => null, 'database' => $file, 'foreign_key_constraints' => false]]);
        DB::purge(self::CONNECTION);

        try {
            return $work(DB::connection(self::CONNECTION));
        } finally {
            // Windows tidak bisa menghapus file yang masih terbuka.
            DB::purge(self::CONNECTION);
        }
    }

    /**
     * Isi database dari luar bisa menjalankan perintah sendiri lewat pemicu dan tampilan, jadi hanya tabel biasa yang diterima.
     *
     * @throws BackupProblem
     */
    public function ensureSound(Connection $database): void
    {
        try {
            $isWhole = $database->scalar('PRAGMA integrity_check') === 'ok';
            $hasOthers = $database->scalar("SELECT COUNT(*) FROM sqlite_master WHERE type NOT IN ('table', 'index') OR sql LIKE 'CREATE VIRTUAL%'") > 0;
        } catch (QueryException) {
            throw BackupProblem::damaged();
        }

        if (! $isWhole || $hasOthers || ! $database->getSchemaBuilder()->hasTable('migrations')) {
            throw BackupProblem::damaged();
        }
    }

    /**
     * Samakan susunan tabelnya dengan versi aplikasi ini.
     *
     * @throws BackupProblem
     */
    public function upgrade(Connection $database): void
    {
        $paths = [database_path('migrations'), ...$this->migrator->paths()];
        $known = array_keys($this->migrator->getMigrationFiles($paths));
        $ran = $database->table('migrations')->pluck('migration')->all();

        if (array_diff($ran, $known) !== []) {
            throw BackupProblem::newer();
        }

        if (array_diff($known, $ran) !== []) {
            $this->migrator->usingConnection(self::CONNECTION, fn () => $this->migrator->run($paths));
        }
    }
}
