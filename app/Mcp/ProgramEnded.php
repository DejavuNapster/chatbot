<?php

namespace App\Mcp;

use Laravel\Mcp\Exceptions\ClientException;

/**
 * Program server berhenti sebelum menjawab.
 */
class ProgramEnded extends ClientException
{
    /** Kode keluar cmd.exe kalau programnya tidak ditemukan. */
    private const NOT_FOUND = [1, 9009];

    public function __construct(public readonly string $output, private readonly ?int $exitCode)
    {
        parent::__construct('The program ended before sending a complete response.');
    }

    public function isMissing(string $command): bool
    {
        return in_array($this->exitCode, self::NOT_FOUND, true) && str_starts_with($this->output, "'") && str_contains(strtok($this->output, "\n"), $command);
    }
}
