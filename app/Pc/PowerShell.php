<?php

namespace App\Pc;

use Illuminate\Support\Facades\Process;
use Throwable;

/**
 * Menjalankan skrip tetap di resources/powershell. Data dikirim lewat masukan sebagai JSON,
 * jadi nama file tidak pernah menjadi bagian dari perintah.
 */
class PowerShell
{
    /**
     * @param  array<array-key, mixed>  $input
     * @param  bool  $isMultithreaded  untuk skrip yang memakai UI Automation. Skrip yang memakai Keranjang Sampah tidak boleh memakainya.
     * @return array<array-key, mixed>
     *
     * @throws PowerShellFailed
     */
    public function run(string $script, array $input = [], int $timeout = 60, bool $isMultithreaded = false): array
    {
        try {
            $result = Process::timeout($timeout)->input(json_encode($input, JSON_THROW_ON_ERROR))->run(self::script($script, $isMultithreaded))->throw();

            return json_decode($result->output(), true, flags: JSON_THROW_ON_ERROR);
        } catch (Throwable $exception) {
            throw new PowerShellFailed('Windows tidak menjawab dengan benar. Coba lagi.', previous: $exception);
        }
    }

    /**
     * @return list<string> cara menjalankan sebuah skrip di resources/powershell
     */
    public static function script(string $name, bool $isMultithreaded = false): array
    {
        return [
            (getenv('SystemRoot') ?: 'C:\Windows').'\System32\WindowsPowerShell\v1.0\powershell.exe',
            ...$isMultithreaded ? ['-MTA'] : [], '-NoProfile', '-NonInteractive', '-ExecutionPolicy', 'Bypass', '-File', resource_path("powershell\\{$name}.ps1"),
        ];
    }
}
