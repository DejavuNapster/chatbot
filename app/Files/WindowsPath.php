<?php

namespace App\Files;

/**
 * Hitungan alamat Windows tanpa menyentuh disk. Huruf besar dan kecil dianggap sama.
 */
class WindowsPath
{
    private const RESERVED = '/^(con|prn|aux|nul|com\d|lpt\d)(\..*)?$/i';

    public static function normalize(string $path): string
    {
        $path = rtrim(str_replace('/', '\\', $path), '\\');

        return str_ends_with($path, ':') ? $path.'\\' : $path;
    }

    /**
     * Benar juga kalau keduanya alamat yang sama.
     */
    public static function isInside(string $path, string $parent): bool
    {
        return str_starts_with(self::comparable($path), self::comparable($parent));
    }

    public static function same(string $a, string $b): bool
    {
        return self::comparable($a) === self::comparable($b);
    }

    /**
     * Windows membuang titik dan spasi di akhir nama, dan memberi arti khusus pada nama seperti CON.
     * Titik dua dipakai untuk aliran data tersembunyi di belakang sebuah file.
     */
    public static function isValidName(string $name): bool
    {
        return $name !== '' && mb_strlen($name) <= 255 && $name !== '..'
            && preg_match('/[<>:"|?*\\\\\/\x00-\x1F]/', $name) === 0
            && ! str_ends_with($name, '.') && ! str_ends_with($name, ' ')
            && preg_match(self::RESERVED, $name) === 0;
    }

    private static function comparable(string $path): string
    {
        return mb_strtolower(rtrim(self::normalize($path), '\\')).'\\';
    }
}
