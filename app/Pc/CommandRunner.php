<?php

namespace App\Pc;

use App\Models\Command;
use Dotenv\Dotenv;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Menjalankan perintah yang disetujui pengguna di proses PowerShell baru, dan mencatat hasilnya sambil berjalan.
 */
class CommandRunner
{
    private const LOOK_EVERY_MICROSECONDS = 50_000;

    private const SAVE_EVERY_SECONDS = 1.0;

    public function __construct(private readonly CommandLock $lock) {}

    /**
     * Baru kembali setelah perintahnya berakhir.
     *
     * @return bool salah kalau perintah lain masih berjalan
     */
    public function run(Command $command): bool
    {
        return $this->lock->during(function () use ($command): bool {
            if ($this->claim($command)) {
                $this->execute($command);
            }

            return true;
        }, waits: false) ?? false;
    }

    /**
     * Perintah yang terhenti karena aplikasi atau PC mati ditandai, supaya jawabannya bisa dilanjutkan.
     */
    public function recover(string $conversationId): void
    {
        $stuck = Command::query()->where('conversation_id', $conversationId)->whereIn('status', [CommandStatus::Running, CommandStatus::Stopping]);

        if ($stuck->exists()) {
            $this->lock->during(fn () => $stuck->update(['status' => CommandStatus::Interrupted, 'finished_at' => now()]), waits: false);
        }
    }

    private function execute(Command $command): void
    {
        try {
            $process = $this->start($command);
        } catch (Throwable) {
            $this->finish($command, CommandStatus::Failed, 'PowerShell tidak bisa dimulai di folder ini. Mungkin foldernya sudah dipindahkan atau dihapus.');

            return;
        }

        $output = new CommandOutput;
        $limit = (int) config('chat.commands.output_shown');
        $deadline = microtime(true) + (int) config('chat.commands.seconds');
        $savedAt = microtime(true);
        $status = null;

        while ($process->running()) {
            $output->add($process->latestOutput());

            $status = match (true) {
                $output->bytes() > (int) config('chat.commands.max_output_bytes') => CommandStatus::Overflowed,
                microtime(true) > $deadline => CommandStatus::TimedOut,
                default => null,
            };

            if ($status === null && microtime(true) - $savedAt >= self::SAVE_EVERY_SECONDS) {
                $savedAt = microtime(true);
                $status = $this->save($command, $output->text($limit)) ? null : CommandStatus::Stopped;
            }

            if ($status !== null) {
                $process->stop(0);

                break;
            }

            usleep(self::LOOK_EVERY_MICROSECONDS);
        }

        $exitCode = $process->wait()->exitCode();
        $output->add($process->latestOutput());
        $output->add($process->latestErrorOutput());

        $this->finish($command, $status ?? CommandStatus::Finished, $output->text($limit), $status === null ? $exitCode : null);
    }

    private function start(Command $command): InvokedProcess
    {
        return Process::path($command->folder)
            ->env($this->withoutAppSecrets())
            // JSON hanya berisi huruf ASCII, jadi tidak ada huruf yang berubah di perjalanan.
            ->input(json_encode(['command' => $command->command], JSON_THROW_ON_ERROR))
            ->forever()
            ->start(PowerShell::script('run-command'));
    }

    /**
     * Laravel menaruh isi .env di lingkungan prosesnya, termasuk kunci yang membuka API key pengguna.
     *
     * @return array<string, false>
     */
    private function withoutAppSecrets(): array
    {
        $file = app()->environmentFilePath();

        return is_file($file) ? array_fill_keys(array_keys(Dotenv::parse((string) file_get_contents($file))), false) : [];
    }

    /** Hanya satu permintaan yang bisa mengambil perintah ini. */
    private function claim(Command $command): bool
    {
        $isClaimed = Command::query()->whereKey($command->id)->where('status', CommandStatus::Pending)
            ->update(['status' => CommandStatus::Running, 'started_at' => now()]) === 1;
        $command->refresh();

        return $isClaimed;
    }

    /**
     * @return bool salah kalau pengguna menekan Stop atau menghapus percakapannya
     */
    private function save(Command $command, string $output): bool
    {
        return Command::query()->whereKey($command->id)->where('status', CommandStatus::Running)->update(['output' => $output]) === 1;
    }

    private function finish(Command $command, CommandStatus $status, string $output, ?int $exitCode = null): void
    {
        Command::query()->whereKey($command->id)
            ->update(['status' => $status, 'output' => $output, 'exit_code' => $exitCode, 'finished_at' => now()]);
    }
}
