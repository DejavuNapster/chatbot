<?php

namespace App\Ai;

/**
 * Seberapa dalam model berpikir. Nilainya sama dengan yang dikenal penyedia.
 */
enum Effort: string
{
    /** Untuk model yang hanya bisa berpikir atau tidak. */
    case Off = 'off';
    case On = 'on';

    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case ExtraHigh = 'xhigh';
    case Max = 'max';

    /**
     * Tingkat yang dikenal aplikasi ini, dari yang paling ringan.
     *
     * @param  array<int, mixed>  $reported  nama tingkat menurut penyedia
     * @return list<self>
     */
    public static function known(array $reported): array
    {
        return array_values(array_filter(self::cases(), fn (self $effort): bool => in_array($effort->value, $reported, true)));
    }

    /**
     * Isian tambahan di permintaan ke penyedia yang lewat SDK.
     *
     * @return array<string, mixed>
     */
    public function requestOptions(ProviderDriver $driver): array
    {
        return match (true) {
            $driver === ProviderDriver::Anthropic => ['output_config' => ['effort' => $this->value]],
            $this === self::Off => ['reasoning_effort' => 'none'],
            // Berpikir adalah keadaan biasa untuk model yang bisa mematikannya.
            $this === self::On => [],
            default => ['reasoning_effort' => $this->value],
        };
    }
}
