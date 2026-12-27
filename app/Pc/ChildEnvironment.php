<?php

namespace App\Pc;

use Dotenv\Dotenv;

/**
 * Lingkungan untuk program yang dijalankan aplikasi ini.
 */
class ChildEnvironment
{
    /**
     * Laravel menaruh isi .env di lingkungan prosesnya, termasuk kunci yang membuka API key pengguna.
     * Folder datanya juga dibuang. Kalau tidak, aplikasi ini yang dijalankan lagi dari proyeknya akan mengubah data pengguna.
     *
     * @return array<string, false> salah berarti variabelnya dibuang
     */
    public static function withoutAppSecrets(): array
    {
        $file = app()->environmentFilePath();

        return array_fill_keys(['CHATBOT_DATA', ...is_file($file) ? array_keys(Dotenv::parse((string) file_get_contents($file))) : []], false);
    }
}
