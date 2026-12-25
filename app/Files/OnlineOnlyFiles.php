<?php

namespace App\Files;

use App\Pc\PowerShell;
use App\Pc\PowerShellFailed;

/**
 * Mengenali file OneDrive yang isinya belum ada di PC ini, tanpa membukanya.
 */
class OnlineOnlyFiles
{
    public function __construct(private readonly PowerShell $powerShell) {}

    /**
     * Buang file yang akan terunduh kalau dibuka.
     *
     * @param  list<string>  $paths
     * @return list<string>
     */
    public function without(array $paths): array
    {
        $synced = array_values(array_filter($paths, fn (string $path): bool => preg_match('/\\\\OneDrive( - [^\\\\]+)?\\\\/i', $path) === 1));

        if ($synced === []) {
            return $paths;
        }

        try {
            return array_values(array_diff($paths, $this->powerShell->run('online-only', $synced, timeout: 15)['found'] ?? []));
        } catch (PowerShellFailed) {
            // Lebih baik melewatkan isinya daripada mengunduh banyak file diam-diam.
            return array_values(array_diff($paths, $synced));
        }
    }
}
