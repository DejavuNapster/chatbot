<?php

namespace App\Browser;

/**
 * Satu elemen halaman yang akan dipakai, menurut browsernya sendiri dan bukan menurut nama yang tampil saja.
 */
final readonly class PageElement
{
    /**
     * @param  string  $kind  link, submit, button, text, choice, toggle, file, atau other
     * @param  ?string  $target  alamat tujuan tautan atau formulirnya
     * @param  bool  $isPrivate  kata sandi, kode OTP, atau kartu
     * @param  bool  $isSearch  kolom atau tombol dari formulir pencarian biasa
     * @param  list<array{name: string, value: string}>  $fields  isi formulirnya, tanpa yang rahasia
     */
    public function __construct(
        public int $number,
        public string $url,
        public string $title,
        public string $kind,
        public string $label,
        public ?string $target = null,
        public bool $isPrivate = false,
        public bool $isSearch = false,
        public bool $hasForm = false,
        public bool $isDisabled = false,
        public array $fields = [],
    ) {}
}
