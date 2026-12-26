<?php

namespace App\Ai;

use App\Models\Provider;
use App\Programs\ProgramFailed;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Ai\Exceptions\InsufficientCreditsException;
use Laravel\Ai\Exceptions\InvalidApiKeyException;
use Laravel\Ai\Exceptions\ProviderConnectionException;
use Laravel\Ai\Exceptions\ProviderOverloadedException;
use Laravel\Ai\Exceptions\RateLimitedException;
use Laravel\Ai\Exceptions\StreamErrorException;
use Throwable;

class ErrorTranslator
{
    private const TOO_LONG = '/context.?(length|window|size)|prompt is too long|too many tokens|input token count/i';

    private const NO_TOOLS = '/support tool use|does not support tools|tools? (is|are) not supported/i';

    private const INVALID_KEY = '/api.?key not valid|API_KEY_INVALID|reported as leaked|unregistered callers/i';

    /**
     * @param  bool  $interrupted  benar kalau sebagian jawaban sudah diterima sebelum gagal
     */
    public function translate(Throwable $exception, Provider $provider, ?string $model = null, bool $interrupted = false): TranslatedError
    {
        $status = $exception instanceof RequestException ? $exception->response->status() : null;
        $detail = $this->detail($exception);
        // Penyedia juga bisa menolak setelah aliran jawabannya dimulai, tanpa status HTTP.
        $streamError = $exception instanceof StreamErrorException ? (string) $exception->error?->type : '';

        return match (true) {
            $exception instanceof ProgramFailed => $exception->error,

            $exception instanceof InvalidApiKeyException,
            $status === 401,
            preg_match(self::INVALID_KEY, $detail) === 1 => new TranslatedError(
                "API key untuk {$provider->name} ditolak. Pastikan key-nya disalin utuh dan masih aktif.".(
                    $provider->driver === ProviderDriver::Gemini ? ' Key yang baru dibuat bisa butuh sekitar satu menit untuk aktif.' : ''
                ),
                needsSettings: true,
            ),

            $exception instanceof InsufficientCreditsException,
            $status === 402 => new TranslatedError(
                "Kredit atau batas biaya {$provider->name} habis. Isi lagi, tunggu kredit berikutnya, atau ganti model.",
                helpUrl: $provider->billingUrl(),
            ),

            $exception instanceof RateLimitedException,
            $status === 429,
            str_contains($streamError, 'rate_limit') => new TranslatedError(
                "Terlalu banyak permintaan ke {$provider->name}, atau kuotanya habis untuk sementara. Tunggu sebentar atau ganti model."
            ),

            $status === 403 => new TranslatedError(
                "{$provider->name} menolak akun atau proyek ini. Periksa tagihan dan verifikasinya di halaman penyedia.",
                helpUrl: $provider->billingUrl(),
            ),

            $exception instanceof ProviderOverloadedException,
            in_array($status, [503, 529], true),
            str_contains($streamError, 'overloaded') => new TranslatedError(
                "Server {$provider->name} sedang sibuk. Coba lagi sebentar lagi."
            ),

            preg_match(self::TOO_LONG, $detail) === 1 => new TranslatedError(
                "Obrolan ini terlalu panjang untuk model {$model}. Buka rincian konteks di kotak tulis lalu tekan Ringkas sekarang, atau pilih model lain."
            ),

            preg_match(self::NO_TOOLS, $detail) === 1 => new TranslatedError(
                "Model {$model} tidak bisa memakai alat. Matikan “Bisa memakai alat” untuk model ini di halaman Model.", needsSettings: true
            ),

            $interrupted => new TranslatedError("Jawaban dari {$provider->name} terputus sebelum selesai."),

            $exception instanceof ProviderConnectionException,
            $exception instanceof ConnectionException => new TranslatedError(
                "Tidak bisa terhubung ke {$provider->name} di {$provider->baseUrl()}. ".(
                    $provider->driver === ProviderDriver::OpenAiCompatible
                        ? 'Pastikan servernya sudah menyala.'
                        : 'Periksa koneksi internet Anda.'
                )
            ),

            $status === 404 => new TranslatedError(
                $model === null
                    ? "Alamat {$provider->name} tidak ditemukan. Periksa alamat server di halaman Model."
                    : "Model {$model} tidak tersedia di {$provider->name}. Ambil ulang daftar model di halaman Model.",
                needsSettings: true,
            ),

            default => new TranslatedError(
                "Terjadi kesalahan saat menghubungi {$provider->name}. Rinciannya ada di log aplikasi."
            ),
        };
    }

    /**
     * Catat rincian teknis tanpa pernah menulis API key.
     */
    public function log(Throwable $exception, Provider $provider, ?string $model = null): void
    {
        $detail = $this->detail($exception);

        if (filled($provider->api_key)) {
            $detail = str_replace($provider->api_key, '[API key]', $detail);
        }

        Log::error('Permintaan ke penyedia AI gagal.', [
            'provider' => $provider->name,
            'model' => $model,
            'exception' => $exception::class,
            'detail' => Str::limit($detail, 1000),
        ]);
    }

    private function detail(Throwable $exception): string
    {
        return $exception instanceof RequestException
            ? $exception->getMessage().' '.$exception->response->body()
            : $exception->getMessage();
    }
}
