<?php

namespace Tests\Concerns;

use App\Models\Command;
use App\Models\Setting;
use App\Pc\CommandStatus;
use App\Pc\PcAccess;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;

trait MakesCommands
{
    /**
     * Perintah yang sudah diajukan, tanpa lewat model.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function command(string $command, array $attributes = []): Command
    {
        return Command::query()->create([
            'conversation_id' => 'percakapan-1',
            'tool_call_id' => 'panggilan-1',
            'arguments' => ['perintah' => $command],
            'command' => $command,
            'purpose' => 'Mencoba',
            'folder' => sys_get_temp_dir(),
            'risks' => [],
            'is_local' => true,
            'status' => CommandStatus::Pending,
            ...$attributes,
        ])->refresh();
    }

    protected function allowCommands(PcAccess $access = PcAccess::All): void
    {
        Setting::setCommandAccess($access);
    }

    /**
     * Tirukan PowerShell, supaya tes alur obrolan tidak menunggu program sungguhan.
     */
    protected function fakePowerShell(string $output = '', int $exitCode = 0): void
    {
        Process::fake([
            '*inspect-command.ps1*' => Process::result(json_encode(['problems' => [], 'elevated' => false, 'commands' => [], 'members' => [], 'redirects' => false])),
            '*run-command.ps1*' => Process::result($output, exitCode: $exitCode),
        ]);
    }

    /**
     * @return list<string> perintah yang benar-benar dijalankan
     */
    protected function executed(): array
    {
        $commands = [];

        // Selalu dijawab salah, supaya semua proses yang tercatat ikut diperiksa.
        Process::assertDidntRun(function (PendingProcess $process) use (&$commands): bool {
            if (str_ends_with(last($process->command), 'run-command.ps1')) {
                $commands[] = json_decode($process->input, true)['command'];
            }

            return false;
        });

        return $commands;
    }
}
