<?php

namespace App\Desktop;

/**
 * Keadaan sebuah jendela seperti yang dilaporkan skrip, sebelum elemennya diberi nomor.
 */
final readonly class WindowState
{
    /**
     * @param  list<array<string, mixed>>  $elements  urut dari atas, dengan kedalamannya di level
     * @param  ?WindowPicture  $picture  tangkapannya, kalau isinya tidak diberitahukan ke Windows atau memang diminta
     */
    public function __construct(public AppWindow $window, public array $elements, public bool $isCut = false, public ?WindowPicture $picture = null) {}
}
