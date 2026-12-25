<?php

namespace App\Antigravity;

use App\Ai\TranslatedError;
use App\Programs\ProgramFailed;
use App\Programs\ResetTime;

/**
 * Antigravity tidak bisa menyelesaikan permintaan.
 */
class AntigravityFailed extends ProgramFailed
{
    public static function notInstalled(): self
    {
        return new self(new TranslatedError('Antigravity CLI tidak ditemukan di PC ini. Hubungkan lagi lewat halaman Model.', needsSettings: true), 'Program agy tidak ditemukan.');
    }

    public static function notSignedIn(string $detail = 'Belum login.'): self
    {
        return new self(new TranslatedError('Antigravity tidak sedang login dengan akun Google. Login lagi lewat halaman Model.', needsSettings: true), $detail);
    }

    public static function signInUnfinished(string $detail): self
    {
        return new self(new TranslatedError('Login belum selesai. Coba lagi, atau jalankan “agy login” di PowerShell lalu klik Periksa lagi.'), $detail);
    }

    public static function unexpectedTool(string $tool): self
    {
        return new self(new TranslatedError('Gemini mencoba memakai alat di luar aplikasi ini, jadi jawabannya dihentikan. Coba lagi.'), "Alat: {$tool}");
    }

    public static function notIsolated(string $version, string $detail): self
    {
        return new self(new TranslatedError("Antigravity versi {$version} memuat alat atau petunjuk di luar aplikasi ini, jadi belum dipakai."), $detail);
    }

    public static function modelMissing(string $model, string $detail): self
    {
        return new self(new TranslatedError("Model {$model} tidak tersedia di langganan Anda. Ambil ulang daftar model di halaman Model.", needsSettings: true), $detail);
    }

    public static function quotaUsedUp(int $resetsAt, string $detail): self
    {
        return new self(new TranslatedError('Jatah langganan Gemini Anda habis.'.ResetTime::describe($resetsAt).' Tunggu atau ganti model.'), $detail);
    }

    public static function stopped(string $detail): self
    {
        return new self(new TranslatedError('Antigravity berhenti sebelum jawabannya selesai. Coba lagi.'), $detail);
    }
}
