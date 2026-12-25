<?php

namespace App\Ai;

final readonly class TranslatedError
{
    /**
     * @param  bool  $needsSettings  benar kalau pengguna perlu membuka halaman pengaturan
     * @param  ?string  $helpUrl  halaman tagihan penyedia, kalau masalahnya diselesaikan di sana
     */
    public function __construct(public string $message, public bool $needsSettings = false, public ?string $helpUrl = null) {}
}
