<?php

namespace App\Chat;

/**
 * Perkiraan ukuran satu permintaan ke model: petunjuk, alat, riwayat, dan pesan barunya.
 */
final readonly class PromptSize
{
    private const TOKENS_PER_IMAGE = 1_500;

    public int $tokens;

    public function __construct(public int $characters, public int $images, public TokenRate $rate)
    {
        $this->tokens = $rate->estimate($characters) + $images * self::TOKENS_PER_IMAGE;
    }
}
