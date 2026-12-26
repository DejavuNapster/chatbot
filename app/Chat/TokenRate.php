<?php

namespace App\Chat;

use Illuminate\Support\Collection;

/**
 * Hubungan antara jumlah huruf dan token pada satu model. Program resmi seperti Claude Code menambahkan petunjuknya sendiri,
 * jadi sebagian tokennya tetap ada berapa pun panjang percakapannya.
 */
final readonly class TokenRate
{
    /** Selisih huruf antara dua laporan, supaya lajunya tidak ditentukan oleh pesan-pesan pendek. */
    private const ENOUGH_CHARACTERS = 4_000;

    public function __construct(public float $perCharacter, private float $fixed = 0) {}

    /**
     * @param  Collection<int, array{characters: int, tokens: int}>  $reports  dari yang terbaru
     * @param  float  $usual  token per huruf yang dipakai sebelum laporannya cukup
     */
    public static function from(Collection $reports, float $usual): self
    {
        if ($reports->isEmpty()) {
            return new self($usual);
        }

        [$shortest, $longest] = [$reports->sortBy('characters')->first(), $reports->sortBy('characters')->last()];
        $difference = $longest['characters'] - $shortest['characters'];
        $perCharacter = $difference < self::ENOUGH_CHARACTERS
            ? $usual
            : min(1, max(0.1, ($longest['tokens'] - $shortest['tokens']) / $difference));

        // Laporan terbaru selalu tepat, dan hanya tambahannya yang diperkirakan.
        return new self($perCharacter, $reports->first()['tokens'] - $reports->first()['characters'] * $perCharacter);
    }

    public function estimate(int $characters): int
    {
        return (int) ceil(max($characters * $this->perCharacter / 2, $this->fixed + $characters * $this->perCharacter));
    }
}
