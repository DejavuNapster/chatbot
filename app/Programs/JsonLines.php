<?php

namespace App\Programs;

use Closure;
use Generator;
use Illuminate\Contracts\Process\InvokedProcess;

/**
 * Membaca pesan dari program yang menulis satu JSON per baris.
 */
class JsonLines
{
    private const LOOK_EVERY_MICROSECONDS = 20_000;

    private const WAITING_EVERY_SECONDS = 1.0;

    /**
     * Pesan sampai prosesnya berakhir. Setiap detik tanpa kabar menghasilkan null, supaya pembacanya sempat berhenti.
     *
     * @param  int  $quietSeconds  batas tanpa kabar sebelum dianggap gagal
     * @param  Closure(): ProgramFailed  $silence
     * @return Generator<int, array<string, mixed>|null>
     */
    public static function read(InvokedProcess $process, int $quietSeconds, Closure $silence): Generator
    {
        $buffer = '';
        $heardAt = $toldAt = microtime(true);

        while (true) {
            // Ditanyakan sebelum membaca, supaya baris terakhirnya tidak terlewat.
            $isRunning = $process->running();
            $output = $process->latestOutput();
            $buffer .= $output;

            while (($end = strpos($buffer, "\n")) !== false) {
                $message = json_decode(substr($buffer, 0, $end), true);
                $buffer = substr($buffer, $end + 1);

                if (is_array($message)) {
                    yield $message;
                }

                // Alat yang lama berjalan di antara dua pesan bukan berarti programnya diam.
                $heardAt = $toldAt = microtime(true);
            }

            if (! $isRunning) {
                return;
            }

            if ($output !== '') {
                continue;
            }

            if (microtime(true) - $heardAt > $quietSeconds) {
                throw $silence();
            }

            if (microtime(true) - $toldAt >= self::WAITING_EVERY_SECONDS) {
                $toldAt = microtime(true);

                yield null;
            }

            usleep(self::LOOK_EVERY_MICROSECONDS);
        }
    }
}
