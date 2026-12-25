<?php

namespace App\Pc;

/**
 * Memeriksa perintah tanpa menjalankannya. Penguraiannya memakai pembaca bahasa milik PowerShell sendiri.
 */
class CommandInspector
{
    private const ELEVATING = ['runas', 'sudo', 'gsudo'];

    public function __construct(private readonly PowerShell $powerShell) {}

    /**
     * @return list<CommandRisk>
     *
     * @throws InvalidCommand
     */
    public function inspect(string $command): array
    {
        $length = (int) config('chat.commands.max_length');

        if ($command === '') {
            throw new InvalidCommand('Isi perintahnya belum ada.');
        }

        if (mb_strlen($command) > $length) {
            throw new InvalidCommand("Perintah ini terlalu panjang. Maksimal {$length} huruf, supaya pengguna bisa membacanya. Pecah menjadi beberapa langkah.");
        }

        try {
            $found = $this->powerShell->run('inspect-command', ['command' => $command], timeout: 20);
        } catch (PowerShellFailed) {
            throw new InvalidCommand('Perintah ini tidak bisa diperiksa sekarang, jadi belum diajukan. Coba lagi.');
        }

        if ($found['problems'] !== []) {
            throw new InvalidCommand("Belum diajukan, karena perintahnya salah tulis:\n- ".implode("\n- ", $found['problems'])."\nPerbaiki untuk Windows PowerShell 5.1, lalu ajukan lagi.");
        }

        if ($found['elevated']) {
            throw new InvalidCommand('Tidak bisa diajukan, karena aplikasi chatbot sedang berjalan sebagai administrator. Minta pengguna menutupnya, lalu membukanya lagi tanpa hak administrator.');
        }

        if (array_any($found['commands'], $this->asksForAdministrator(...))) {
            throw new InvalidCommand('Tidak bisa diajukan, karena perintah ini meminta hak administrator. Cari cara tanpa hak itu, atau jelaskan kepada pengguna cara melakukannya sendiri.');
        }

        return CommandRisk::among($found['commands'], $found['members'], $found['redirects'], $command);
    }

    /**
     * @param  array{name: ?string, arguments: list<string>}  $command
     */
    private function asksForAdministrator(array $command): bool
    {
        $words = array_map(fn (string $word): string => mb_strtolower(trim($word, '\'"')), $command['arguments']);
        $name = mb_strtolower(preg_replace('/\.exe$/i', '', (string) $command['name']));

        return in_array($name, self::ELEVATING, true) || ($name === 'start-process' && in_array('runas', $words, true));
    }
}
