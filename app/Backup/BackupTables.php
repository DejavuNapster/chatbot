<?php

namespace App\Backup;

use App\Models\Memory;
use App\Models\ProviderModel;
use App\Models\Skill;
use App\Models\ToolServer;
use App\Models\Upload;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Connection;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;

/**
 * Tabel mana yang ikut di cadangan, dan cara memindahkan isinya.
 */
class BackupTables
{
    /** Induk selalu sebelum anaknya, karena urutan ini dipakai saat mengisi. */
    public const CARRIED = [
        'providers', 'provider_models',
        'agent_conversations', 'agent_conversation_messages', 'conversation_summaries', 'uploads',
        'commands', 'file_plans', 'file_plan_items',
        'tool_servers', 'server_tools', 'tool_uses', 'permission_requests', 'browser_actions', 'desktop_actions',
        'skills', 'skill_files', 'skill_drafts',
        'memories', 'memory_changes',
    ];

    /** Akun, izin, dan folder milik PC tempat aplikasi berjalan. Sisanya hanya berguna sementara. */
    public const LEFT_OUT = [
        'users', 'settings', 'folders', 'browser_sites', 'desktop_apps', 'sessions', 'password_reset_tokens',
        'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'migrations',
    ];

    /** Kolom yang terkunci dengan kunci PC ini. */
    public const SECRETS = [
        'providers' => ['api_key'],
        'tool_servers' => ['args', 'env', 'url', 'headers'],
    ];

    /**
     * @return array<string, int>
     */
    public static function counts(Connection $database): array
    {
        $tables = [
            'Percakapan' => new Conversation, 'Pesan' => new ConversationMessage, 'Ingatan' => new Memory, 'Skill' => new Skill,
            'Model' => new ProviderModel, 'Server alat' => new ToolServer, 'File' => new Upload,
        ];

        return array_map(fn ($model): int => $database->table($model->getTable())->count(), $tables);
    }

    public static function changeLock(Connection $database, Encrypter $from, Encrypter $to): void
    {
        foreach (self::SECRETS as $table => $columns) {
            foreach ($database->table($table)->get(['id', ...$columns]) as $row) {
                $database->table($table)->where('id', $row->id)->update(array_map(
                    fn (string $column): ?string => self::relock($row->{$column}, $from, $to),
                    array_combine($columns, $columns),
                ));
            }
        }
    }

    /**
     * Ganti isi semua tabel dengan isi database lain. Kalau gagal, SQLite mengembalikan semuanya.
     */
    public static function replaceWith(string $file): void
    {
        $database = DB::connection();
        $database->statement('ATTACH DATABASE ? AS incoming', [$file]);
        // Tidak bisa diubah di dalam transaksi. Tanpa ini, mengosongkan induk ikut mengubah anaknya satu per satu.
        $database->statement('PRAGMA foreign_keys = OFF');

        try {
            $database->transaction(function () use ($database): void {
                foreach (array_reverse(self::CARRIED) as $table) {
                    $database->statement("DELETE FROM main.\"{$table}\"");
                }

                foreach (self::CARRIED as $table) {
                    // Urutan kolomnya bisa berbeda kalau database itu berasal dari versi lama.
                    $columns = '"'.implode('", "', $database->getSchemaBuilder()->getColumnListing($table)).'"';
                    $database->statement("INSERT INTO main.\"{$table}\" ({$columns}) SELECT {$columns} FROM incoming.\"{$table}\"");
                }
            });
        } finally {
            $database->statement('PRAGMA foreign_keys = ON');
            $database->statement('DETACH DATABASE incoming');
        }
    }

    private static function relock(?string $value, Encrypter $from, Encrypter $to): ?string
    {
        try {
            return $value === null ? null : $to->encryptString($from->decryptString($value));
        } catch (DecryptException) {
            // Terkunci dengan kunci yang sudah hilang, jadi memang tidak bisa dipakai lagi.
            return null;
        }
    }
}
