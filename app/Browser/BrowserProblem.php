<?php

namespace App\Browser;

use RuntimeException;

/**
 * Browsernya tidak bisa melakukan yang diminta. Pesannya untuk pengguna dan model.
 */
class BrowserProblem extends RuntimeException
{
    public static function notInstalled(): self
    {
        return new self('Chrome dan Edge tidak ditemukan di PC ini. Pasang salah satunya, lalu coba lagi.');
    }

    public static function notStarted(): self
    {
        return new self('Browser tidak bisa dibuka. Tutup jendela browser AI kalau masih terbuka, lalu coba lagi.');
    }

    public static function disconnected(): self
    {
        return new self('Sambungan ke browser terputus. Mungkin jendelanya ditutup. Buka lagi halamannya dengan buka_situs.');
    }

    public static function notAnswering(): self
    {
        return new self('Halamannya tidak menjawab. Coba lagi, atau buka ulang dengan buka_situs.');
    }

    public static function gone(): self
    {
        return new self('Elemen dengan nomor itu sudah tidak ada. Baca lagi halamannya dengan baca_halaman, lalu pakai nomor yang baru.');
    }
}
