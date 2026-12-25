<?php

namespace App\Ai;

/**
 * Keterangan untuk pengguna selama model memakai alat.
 */
class ToolActivity
{
    /**
     * @param  array<string, mixed>  $arguments  kosong kalau model masih menulisnya
     */
    public static function describe(string $tool, array $arguments): ?string
    {
        $name = basename(str_replace('\\', '/', is_string($arguments['jalur'] ?? null) ? $arguments['jalur'] : ''));

        return match ($tool) {
            'lihat_folder' => $name === '' ? 'Melihat folder…' : "Melihat isi {$name}…",
            'cari_file' => 'Mencari file…',
            'baca_file' => $name === '' ? 'Membaca file…' : "Membaca {$name}…",
            'ajukan_perubahan' => 'Menyusun rencana perubahan…',
            'tulis_file', 'ubah_file' => $name === '' ? 'Menyiapkan perubahan file…' : "Menyiapkan perubahan {$name}…",
            'jalankan_perintah' => 'Menyiapkan perintah PowerShell…',
            'kondisi_pc' => 'Memeriksa kondisi PC…',
            'cari_percakapan' => 'Mencari percakapan lama…',
            'pakai_jurus' => is_string($arguments['nama'] ?? null) ? "Membuka jurus {$arguments['nama']}…" : 'Membuka jurus…',
            'ajukan_jurus' => 'Menyusun draf jurus…',
            default => null,
        };
    }
}
