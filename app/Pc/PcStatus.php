<?php

namespace App\Pc;

use Illuminate\Support\Number;

class PcStatus
{
    public function __construct(private readonly PowerShell $powerShell) {}

    /**
     * Kondisi PC saat ini dalam bentuk kalimat untuk model.
     *
     * @throws PowerShellFailed
     */
    public function describe(): string
    {
        $status = $this->powerShell->run('pc-status', timeout: 30);

        return implode("\n", [
            'Kondisi PC saat ini ('.now()->format('Y-m-d H:i').'):',
            ...array_map(fn (array $disk): string => "- Disk {$disk['name']} terisi {$this->used($disk)}, kosong {$this->size($disk['free'])} dari {$this->size($disk['total'])}", $status['disks']),
            "- Memori terpakai {$this->used($status['memory'])}, yaitu {$this->size($status['memory']['total'] - $status['memory']['free'])} dari {$this->size($status['memory']['total'])}",
            "- Prosesor {$status['processor']['name']} terpakai {$status['processor']['load']}%",
            ...array_map(fn (array $card): string => "- Kartu grafis {$card['name']} terpakai {$card['load']}%, memori grafis {$card['used']} dari {$card['total']} MB, suhu {$card['temperature']} derajat C", $status['graphics']),
            "- Menyala sejak {$status['started_at']}",
            '- Program dengan memori terbesar: '.$this->programs($status['by_memory'], fn (array $program): string => $this->size($program['memory'])),
            '- Program dengan pemakaian prosesor terbesar: '.$this->programs($status['by_processor'], fn (array $program): string => $program['processor'].'%'),
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $programs
     * @param  callable(array<string, mixed>): string  $amount
     */
    private function programs(array $programs, callable $amount): string
    {
        return $programs === [] ? 'tidak ada yang menonjol' : implode(', ', array_map(fn (array $program): string => "{$program['name']} {$amount($program)}", $programs));
    }

    /**
     * Dihitungkan, karena model sering tertukar antara yang terisi dan yang kosong.
     *
     * @param  array{free: int|float, total: int|float}  $space
     */
    private function used(array $space): string
    {
        return round(100 * (1 - $space['free'] / max(1, $space['total']))).'%';
    }

    private function size(int|float $bytes): string
    {
        return Number::fileSize($bytes, maxPrecision: 1);
    }
}
