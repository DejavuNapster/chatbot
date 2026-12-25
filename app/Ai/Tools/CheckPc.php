<?php

namespace App\Ai\Tools;

use App\Files\TurnFiles;
use App\Pc\PcStatus;
use App\Pc\PowerShellFailed;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class CheckPc implements Tool
{
    public function __construct(private readonly PcStatus $status, private readonly TurnFiles $turn) {}

    public function name(): string
    {
        return 'kondisi_pc';
    }

    public function description(): string
    {
        return 'Lihat kondisi PC pengguna saat ini: ruang disk, memori, prosesor, kartu grafis, dan program yang paling berat.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): string
    {
        $this->turn->touchPc();

        try {
            return $this->status->describe();
        } catch (PowerShellFailed $exception) {
            return $exception->getMessage();
        }
    }
}
