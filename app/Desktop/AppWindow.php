<?php

namespace App\Desktop;

/**
 * Aplikasi yang akan dipakai, beserta jendelanya kalau sudah terbuka.
 */
final readonly class AppWindow
{
    /**
     * @param  string  $key  nama paket dari Store, atau nama file programnya
     * @param  ?int  $handle  nomor jendela dari Windows
     * @param  ?string  $launch  nomor aplikasi di menu Start, untuk membukanya
     */
    public function __construct(
        public string $key,
        public string $name,
        public ?int $handle = null,
        public ?string $launch = null,
        public string $title = '',
        public string $file = '',
        public bool $isElevated = false,
    ) {}
}
