<?php

namespace App\Files;

use RuntimeException;

/**
 * Rencana dari model tidak bisa diajukan. Pesannya untuk model, supaya bisa memperbaikinya.
 */
class InvalidPlan extends RuntimeException
{
    private const MAX_PROBLEMS = 5;

    /**
     * @param  list<string>  $problems
     */
    public static function because(array $problems): self
    {
        $problems = array_values(array_unique($problems));
        $rest = count($problems) - self::MAX_PROBLEMS;

        return new self(implode("\n", [
            'Belum diajukan kepada pengguna, karena:',
            ...array_map(fn (string $problem): string => "- {$problem}", array_slice($problems, 0, self::MAX_PROBLEMS)),
            ...$rest > 0 ? ["- dan {$rest} masalah lain"] : [],
            'Perbaiki, lalu ajukan lagi seluruhnya.',
        ]));
    }

    /**
     * @param  list<string>  $paths
     */
    public static function refused(array $paths): self
    {
        $names = implode(', ', array_slice($paths, 0, self::MAX_PROBLEMS)).(count($paths) > self::MAX_PROBLEMS ? ', dan lainnya' : '');

        return new self("Belum diajukan, karena pengguna baru saja menolak {$names}. Jangan mengajukannya lagi. Kalau tidak ada langkah lain, selesaikan jawabanmu sekarang.");
    }
}
