<?php

namespace App\Backup;

use App\Files\PlanItemStatus;
use App\Files\PlanStatus;
use App\Models\Provider;
use App\Models\User;
use App\Pc\CommandStatus;
use App\Permissions\PermissionStatus;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use SensitiveParameter;
use Throwable;
use ZipArchive;

/**
 * Membuka file cadangan ke folder kerja dan menyesuaikannya dengan PC ini. Data yang sekarang belum berubah.
 */
class BackupOpener
{
    private const UPLOAD = '~^uploads/[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}\.[a-z0-9]{1,5}$~D';

    public function __construct(
        private readonly BackupFolder $folders,
        private readonly BackupDatabase $database,
        private readonly Encrypter $encrypter,
    ) {}

    /**
     * @return array{id: string, version: ?string, made_at: ?string, rows: list<array{label: string, backup: int, current: int}>, servers: int, no_longer_local: list<string>}
     *
     * @throws BackupProblem
     */
    public function open(string $file, #[SensitiveParameter] string $password): array
    {
        $id = $this->folders->create();
        $folder = $this->folders->path($id);

        try {
            $key = BackupFile::unlock($file, $folder.'/isi.zip', $password);
            $about = $this->unpack($folder.'/isi.zip', $folder);
            File::delete($folder.'/isi.zip');

            return ['id' => $id, ...$about, ...$this->database->on($folder.'/'.BackupFolder::DATABASE, fn (Connection $database): array => $this->adapt($database, $key))];
        } catch (Throwable $exception) {
            $this->folders->delete($id);

            throw $exception instanceof QueryException ? BackupProblem::damaged() : $exception;
        }
    }

    /**
     * @return array{version: ?string, made_at: ?string}
     */
    private function unpack(string $file, string $folder): array
    {
        $zip = new ZipArchive;

        if ($zip->open($file, ZipArchive::RDONLY) !== true) {
            throw BackupProblem::damaged();
        }

        try {
            $entries = array_map(fn (int $index): array => $zip->statIndex($index), range(0, $zip->numFiles - 1));

            if (array_sum(array_column($entries, 'size')) > (int) config('chat.backup.max_unpacked_bytes')) {
                throw BackupProblem::damaged();
            }

            foreach ($entries as ['name' => $name, 'size' => $size]) {
                if ($name === 'isi.json') {
                    continue;
                }

                if ($name !== BackupFolder::DATABASE && preg_match(self::UPLOAD, $name) !== 1) {
                    throw BackupProblem::damaged();
                }

                $this->extract($zip, $name, $size, "{$folder}/{$name}");
            }

            $about = json_decode((string) $zip->getFromName('isi.json'), true);
            $text = fn (string $name): ?string => is_string($about[$name] ?? null) ? $about[$name] : null;

            return ['version' => $text('version'), 'made_at' => $text('made_at')];
        } finally {
            $zip->close();
        }
    }

    private function extract(ZipArchive $zip, string $name, int $size, string $target): void
    {
        $in = $zip->getStream($name) ?: throw BackupProblem::damaged();
        $out = fopen($target, 'wb');

        try {
            // Ukuran yang tertulis di ZIP bisa berbeda dari isinya.
            $written = @stream_copy_to_stream($in, $out, $size + 1);
        } finally {
            fclose($in);
            fclose($out);
        }

        if ($written !== $size) {
            throw disk_free_space(dirname($target)) < $size ? BackupProblem::notSaved() : BackupProblem::damaged();
        }
    }

    /**
     * @return array{rows: list<array{label: string, backup: int, current: int}>, servers: int, no_longer_local: list<string>}
     */
    private function adapt(Connection $database, BackupKey $key): array
    {
        $this->database->ensureSound($database);
        $this->database->upgrade($database);

        if ($database->table('uploads')->pluck('path')->contains(fn (string $path): bool => preg_match(self::UPLOAD, $path) !== 1)) {
            throw BackupProblem::damaged();
        }

        BackupTables::changeLock($database, $key->secrets, $this->encrypter);

        return $database->transaction(function () use ($database): array {
            $this->closeHistory($database);
            $noLongerLocal = $this->removeAccess($database);
            $current = BackupTables::counts(DB::connection());

            return [
                'rows' => collect(BackupTables::counts($database))->map(fn (int $count, string $label): array => ['label' => $label, 'backup' => $count, 'current' => $current[$label]])->values()->all(),
                'servers' => $database->table('tool_servers')->count(),
                'no_longer_local' => $noLongerLocal,
            ];
        });
    }

    /** Usulan lama dibuat untuk file dan keadaan PC asalnya. Di sini hanya menjadi catatan. */
    private function closeHistory(Connection $database): void
    {
        foreach (['commands', 'tool_uses', 'browser_actions', 'desktop_actions'] as $table) {
            $database->table($table)->where('status', CommandStatus::Pending)->update(['status' => CommandStatus::Cancelled]);
            $database->table($table)->whereIn('status', [CommandStatus::Running, CommandStatus::Stopping])->update(['status' => CommandStatus::Interrupted]);
        }

        $database->table('file_plan_items')
            ->whereIn('file_plan_id', $database->table('file_plans')->where('status', PlanStatus::Running)->select('id'))
            ->where('status', PlanItemStatus::Pending)
            ->update(['status' => PlanItemStatus::Failed, 'note' => 'terhenti di tengah jalan']);
        $database->table('file_plans')->where('status', PlanStatus::Running)->update(['status' => PlanStatus::Applied]);
        $database->table('file_plans')->where('status', PlanStatus::Pending)->update(['status' => PlanStatus::Cancelled]);
        $database->table('file_plan_items')->update(['undo' => null]);
        $database->table('permission_requests')->where('status', PermissionStatus::Pending)->update(['status' => PermissionStatus::Cancelled]);
        // Folder milik PC asalnya. Nomor yang sama di PC ini bisa menunjuk folder lain.
        $database->table('permission_requests')->update(['folder_id' => null]);
    }

    /**
     * File cadangan tidak boleh membuka akses yang belum diberikan pengguna di PC ini.
     *
     * @return list<string> nama model yang tidak lagi dianggap lokal, jadi tidak bisa membaca yang khusus lokal
     */
    private function removeAccess(Connection $database): array
    {
        $owner = User::owner()->id;
        $database->table('agent_conversations')->update(['is_automatic' => false]);

        foreach (['agent_conversations', 'agent_conversation_messages'] as $table) {
            $database->table($table)->whereNotNull('participant_id')->update(['participant_id' => $owner]);
        }

        $database->table('tool_servers')->update(['connected_at' => null, 'problem' => null]);
        $database->table('server_tools')->update(['runs_directly' => false]);

        $outside = $database->table('providers')->where('is_local', true)->get(['id', 'name', 'url'])
            ->reject(fn (object $provider): bool => Provider::runsOnThisComputer($provider->url));
        $database->table('providers')->whereIn('id', $outside->pluck('id'))->update(['is_local' => false]);

        return $outside->pluck('name')->values()->all();
    }
}
