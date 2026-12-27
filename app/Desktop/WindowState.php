<?php

namespace App\Desktop;

/**
 * Keadaan sebuah jendela seperti yang dilaporkan skrip, sebelum elemennya diberi nomor.
 */
final readonly class WindowState
{
    /**
     * @param  list<array<string, mixed>>  $elements  urut dari atas, dengan kedalamannya di level
     */
    public function __construct(public AppWindow $window, public array $elements, public bool $isCut = false) {}
}
