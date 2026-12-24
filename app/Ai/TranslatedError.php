<?php

namespace App\Ai;

final readonly class TranslatedError
{
    /**
     * @param  bool  $needsSettings  benar kalau pengguna perlu membuka halaman pengaturan
     */
    public function __construct(public string $message, public bool $needsSettings = false) {}
}
