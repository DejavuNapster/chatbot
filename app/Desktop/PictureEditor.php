<?php

namespace App\Desktop;

use Closure;
use GdImage;

/**
 * Menandai dan memotong tangkapan jendela.
 */
class PictureEditor
{
    /** Gambar yang lebih besar hanya menghabiskan konteks, karena penyedia mengecilkannya sendiri. */
    private const MAX_SIDE = 1_568;

    private const MAX_PNG_BYTES = 2_000_000;

    private const FONT = 5;

    /** Bagian di sekitar elemen yang ikut di potongannya, supaya pengguna mengenali tempatnya. */
    private const MARGIN_X = 160;

    private const MARGIN_Y = 60;

    public static function isAvailable(): bool
    {
        return extension_loaded('gd');
    }

    /**
     * Gambar untuk model: setiap ikon dan kotak diberi bingkai merah dan nomornya.
     *
     * @return ?array{mime: string, data: string} base64, atau kosong kalau gambarnya tidak bisa dibuka
     */
    public function numbered(WindowView $view): ?array
    {
        $image = $view->picture === null ? null : self::open($view->picture->png);

        if ($image === null) {
            return null;
        }

        $scale = min(1, self::MAX_SIDE / max(imagesx($image), imagesy($image)));

        if ($scale < 1) {
            $image = imagescale($image, (int) round(imagesx($image) * $scale), (int) round(imagesy($image) * $scale));
        }

        foreach ($view->elements as $element) {
            if (in_array($element->type, [WindowPicture::ICON, WindowPicture::BOX], true)) {
                $this->mark($image, $view->picture->boxOf($element)->scaled($scale), (string) $element->number);
            }
        }

        $png = self::written(fn (): bool => imagepng($image));

        return strlen($png) <= self::MAX_PNG_BYTES
            ? ['mime' => 'image/png', 'data' => base64_encode($png)]
            : ['mime' => 'image/jpeg', 'data' => base64_encode(self::written(fn (): bool => imagejpeg($image, null, 88)))];
    }

    /** Potongan di sekitar satu elemen untuk kartu persetujuan, sebagai PNG. */
    public function around(WindowPicture $picture, WindowElement $element): ?string
    {
        $image = self::open($picture->png);

        if ($image === null) {
            return null;
        }

        $box = $picture->boxOf($element);
        $this->frame($image, $box);
        $left = max(0, $box->x - self::MARGIN_X);
        $top = max(0, $box->y - self::MARGIN_Y);
        $cut = imagecrop($image, [
            'x' => $left,
            'y' => $top,
            'width' => max(1, min(imagesx($image), $box->x + $box->width + self::MARGIN_X) - $left),
            'height' => max(1, min(imagesy($image), $box->y + $box->height + self::MARGIN_Y) - $top),
        ]);

        return $cut === false ? null : self::written(fn (): bool => imagepng($cut));
    }

    private function mark(GdImage $image, PictureBox $box, string $number): void
    {
        $this->frame($image, $box);
        $width = imagefontwidth(self::FONT) * strlen($number) + 4;
        $height = imagefontheight(self::FONT);
        $x = max(0, min(imagesx($image) - $width, $box->x - 2));
        $below = $box->y + $box->height + 4;
        $y = $below + $height > imagesy($image) ? max(0, $box->y - $height - 4) : $below;

        imagefilledrectangle($image, $x, $y, $x + $width, $y + $height, self::red($image));
        imagestring($image, self::FONT, $x + 2, $y, $number, (int) imagecolorallocate($image, 255, 255, 255));
    }

    private function frame(GdImage $image, PictureBox $box): void
    {
        foreach ([2, 3] as $gap) {
            imagerectangle($image, $box->x - $gap, $box->y - $gap, $box->x + $box->width + $gap, $box->y + $box->height + $gap, self::red($image));
        }
    }

    private static function red(GdImage $image): int
    {
        return (int) imagecolorallocate($image, 220, 20, 20);
    }

    private static function open(string $png): ?GdImage
    {
        $image = self::isAvailable() && $png !== '' ? @imagecreatefromstring($png) : false;

        if ($image === false) {
            return null;
        }

        imagepalettetotruecolor($image);

        return $image;
    }

    /**
     * @param  Closure(): bool  $write
     */
    private static function written(Closure $write): string
    {
        ob_start();
        $write();

        return (string) ob_get_clean();
    }
}
