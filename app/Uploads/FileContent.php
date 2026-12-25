<?php

namespace App\Uploads;

/**
 * Memeriksa isi file, karena ekstensi bisa saja salah atau sengaja diganti.
 */
class FileContent
{
    public const IMAGE_MIMES = [
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    public static function matches(string $path, string $extension): bool
    {
        $head = (string) file_get_contents($path, length: 8192);

        return match (true) {
            isset(self::IMAGE_MIMES[$extension]) => mime_content_type($path) === self::IMAGE_MIMES[$extension],
            $extension === 'pdf' => str_contains(substr($head, 0, 1024), '%PDF-'),
            in_array($extension, ['docx', 'xlsx'], true) => str_starts_with($head, "PK\x03\x04"),
            // Teks UTF-16 dari Excel atau Notepad punya byte nol, tetapi selalu diawali penanda BOM.
            default => ! str_contains($head, "\0") || str_starts_with($head, "\xFF\xFE") || str_starts_with($head, "\xFE\xFF"),
        };
    }
}
