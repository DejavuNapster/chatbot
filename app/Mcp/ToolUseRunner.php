<?php

namespace App\Mcp;

use App\Models\ToolUse;
use App\Pc\CommandOutput;
use App\Pc\CommandStatus;

/**
 * Menjalankan alat dari server, dan mencatat hasilnya.
 */
class ToolUseRunner
{
    /** Menyambung dan memanggil masing-masing punya batas waktu, ditambah sedikit kelonggaran. */
    private const SPARE_SECONDS = 30;

    /** Jalankan alat yang disetujui pengguna di proses server yang baru. */
    public function run(ToolUse $use): void
    {
        if (! $this->claim($use) || $use->tool === null) {
            return;
        }

        $connection = new ServerConnection($use->tool->server, fn (): bool => ToolUse::query()->whereKey($use->id)->where('status', CommandStatus::Running)->doesntExist());

        try {
            $this->execute($use, $connection);
        } finally {
            $connection->close();
        }
    }

    /** Sambungannya milik pemanggil, supaya beberapa alat dalam satu jawaban memakai proses server yang sama. */
    public function execute(ToolUse $use, ServerConnection $connection): void
    {
        try {
            $output = $connection->call((string) $use->tool?->name, $use->arguments);
            $this->finish($use, CommandStatus::Finished, $output->text, $output->isError);
        } catch (CallStopped) {
            $this->finish($use, CommandStatus::Stopped);
        } catch (ServerTimedOut $exception) {
            $this->finish($use, CommandStatus::TimedOut, $exception->getMessage());
        } catch (ServerFailed $exception) {
            $this->finish($use, CommandStatus::Failed, $exception->getMessage());
        }
    }

    /** Alat yang terhenti karena aplikasi atau PC mati ditandai, supaya jawabannya bisa dilanjutkan. */
    public function recover(string $conversationId): void
    {
        ToolUse::query()->where('conversation_id', $conversationId)->where('status', CommandStatus::Running)
            ->where('started_at', '<', now()->subSeconds(2 * (int) config('chat.tools.seconds') + self::SPARE_SECONDS))
            ->update(['status' => CommandStatus::Interrupted, 'finished_at' => now()]);
    }

    /** Hanya satu permintaan yang bisa mengambil pemakaian ini. */
    private function claim(ToolUse $use): bool
    {
        $isClaimed = ToolUse::query()->whereKey($use->id)->where('status', CommandStatus::Pending)
            ->update(['status' => CommandStatus::Running, 'started_at' => now()]) === 1;
        $use->refresh();

        return $isClaimed;
    }

    /** Kalau pengguna sudah menekan Stop, keadaannya tidak ditimpa. */
    private function finish(ToolUse $use, CommandStatus $status, string $output = '', bool $isError = false): void
    {
        ToolUse::query()->whereKey($use->id)->where('status', CommandStatus::Running)->update([
            'status' => $status,
            'is_error' => $isError,
            'output' => CommandOutput::shorten($output, (int) config('chat.tools.output_shown')),
            'finished_at' => now(),
        ]);
        $use->refresh();
    }
}
