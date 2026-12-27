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
            'minta_izin' => 'Menyiapkan permintaan izin…',
            'kondisi_pc' => 'Memeriksa kondisi PC…',
            'cari_percakapan' => 'Mencari percakapan lama…',
            'pakai_skill' => is_string($arguments['nama'] ?? null) ? "Membuka skill {$arguments['nama']}…" : 'Membuka skill…',
            'baca_file_skill' => is_string($arguments['berkas'] ?? null) && is_string($arguments['nama'] ?? null)
                ? 'Membaca '.basename(str_replace('\\', '/', $arguments['berkas']))." dari skill {$arguments['nama']}…"
                : 'Membaca berkas skill…',
            'ajukan_skill' => 'Menyusun draf skill…',
            default => null,
        };
    }
}
