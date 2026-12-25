<?php

namespace App\Memory;

/**
 * Mengambil kata penting dari sebuah kalimat, untuk mencari dan membandingkan.
 */
class Keywords
{
    private const COMMON = [
        'ada', 'adalah', 'akan', 'aku', 'anda', 'apa', 'atau', 'bukan', 'dalam', 'dan', 'dari', 'dengan', 'di', 'dia', 'ini',
        'itu', 'jadi', 'juga', 'kalau', 'kamu', 'karena', 'ke', 'kita', 'lagi', 'lebih', 'mau', 'ingin', 'oleh', 'pada',
        'pengguna', 'pernah', 'saat', 'saja', 'saya', 'sebagai', 'sedang', 'sekarang', 'seperti', 'si', 'sudah', 'telah',
        'tentang', 'tidak', 'untuk', 'ya', 'yang', 'the', 'and', 'is', 'of', 'to', 'in',
    ];

    /**
     * @return list<string>
     */
    public static function from(string $text): array
    {
        preg_match_all('/[\p{L}\d]{2,}/u', mb_strtolower($text), $words);

        return array_values(array_diff(array_unique($words[0]), self::COMMON));
    }
}
