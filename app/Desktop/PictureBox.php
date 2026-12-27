<?php

namespace App\Desktop;

/**
 * Letak satu elemen di tangkapan jendela, dalam piksel.
 */
final readonly class PictureBox
{
    public function __construct(public int $x, public int $y, public int $width, public int $height) {}

    public function scaled(float $scale): self
    {
        return new self((int) round($this->x * $scale), (int) round($this->y * $scale), (int) round($this->width * $scale), (int) round($this->height * $scale));
    }
}
