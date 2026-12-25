<?php

namespace App\Claude;

use App\Ai\TranslatedError;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Claude Code tidak bisa menyelesaikan permintaan. Pesan untuk pengguna sudah disiapkan, dan rincian teknisnya untuk log.
 */
class ClaudeFailed extends RuntimeException
{
    private function __construct(public readonly TranslatedError $error, string $detail)
    {
        parent::__construct($detail);
    }

    public static function notInstalled(): self
    {
        return new self(new TranslatedError('Claude Code tidak ditemukan di PC ini. Hubungkan lagi lewat Pengaturan.', needsSettings: true), 'Program claude tidak ditemukan.');
    }

    public static function notSignedIn(string $detail = 'Belum login.'): self
    {
        return new self(new TranslatedError('Claude Code tidak sedang login dengan langganan Claude. Login lagi lewat Pengaturan.', needsSettings: true), $detail);
    }

    public static function signInUnfinished(string $detail): self
    {
        return new self(new TranslatedError('Login belum selesai. Coba lagi, atau jalankan “claude auth login” di PowerShell lalu klik Periksa lagi.'), $detail);
    }

    /**
     * @param  list<string>  $tools
     */
    public static function unexpectedTools(array $tools): self
    {
        return new self(new TranslatedError('Alat Claude Code berbeda dari alat aplikasi ini, jadi jawabannya dihentikan.'), 'Daftar alat: '.implode(', ', $tools));
    }

    public static function stopped(string $detail): self
    {
        return new self(new TranslatedError('Claude Code berhenti sebelum jawabannya selesai. Coba lagi.'), $detail);
    }

    /**
     * @param  ?string  $category  jenis kesalahan menurut Claude Code
     * @param  ?int  $resetsAt  waktu jatahnya pulih, dalam detik Unix
     */
    public static function reported(?string $category, string $detail, string $model, ?int $resetsAt = null): self
    {
        return match (true) {
            in_array($category, ['authentication_failed', 'oauth_org_not_allowed'], true) => self::notSignedIn($detail),
            $category === 'rate_limit' => new self(new TranslatedError('Jatah langganan Claude Anda habis.'.self::resetTime($resetsAt).' Tunggu atau ganti model.'), $detail),
            $category === 'billing_error' => new self(new TranslatedError('Langganan Claude Anda tidak bisa dipakai untuk model ini. Periksa langganannya di claude.ai atau ganti model.'), $detail),
            $category === 'model_not_found' => new self(new TranslatedError("Model {$model} tidak tersedia di langganan Anda. Ambil ulang daftar model di Pengaturan.", needsSettings: true), $detail),
            in_array($category, ['overloaded', 'server_error'], true) => new self(new TranslatedError('Server Claude sedang sibuk. Coba lagi sebentar lagi.'), $detail),
            preg_match('/prompt is too long|context.?(length|window)/i', $detail) === 1 => new self(new TranslatedError("Obrolan ini terlalu panjang untuk model {$model}. Mulai obrolan baru atau pilih model lain."), $detail),
            default => self::stopped($detail),
        };
    }

    private static function resetTime(?int $resetsAt): string
    {
        if ($resetsAt === null) {
            return '';
        }

        $time = Carbon::createFromTimestamp($resetsAt, config('app.timezone'))->locale('id');

        return ' Pulih '.($time->isToday() ? 'hari ini' : $time->isoFormat('dddd, D MMMM')).' pukul '.$time->format('H.i').'.';
    }
}
