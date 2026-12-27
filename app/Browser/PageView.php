<?php

namespace App\Browser;

use App\Ai\TextView;
use Illuminate\Support\Str;

/**
 * Isi halaman yang sedang terbuka di browser.
 */
final readonly class PageView extends TextView
{
    /**
     * @param  list<string>  $lines
     */
    public function __construct(public string $url, string $title, array $lines)
    {
        parent::__construct($title, $lines);
    }

    protected function noun(): string
    {
        return 'halaman';
    }

    protected function reader(): string
    {
        return 'baca_halaman';
    }

    protected function place(): string
    {
        return $this->url;
    }

    protected function isSamePlace(TextView $other): bool
    {
        return $other instanceof self && Str::before($other->url, '#') === Str::before($this->url, '#');
    }
}
