<?php

namespace App\Updates;

use Carbon\CarbonInterface;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;

/**
 * Menanyakan versi terbaru ke repo rilis, dan mengingat jawabannya supaya GitHub tidak dihubungi di setiap halaman.
 */
class ReleaseCheck
{
    private const KEY = 'latest-release';

    private const HOURS = 24;

    private const HOURS_AFTER_FAILURE = 1;

    private const SECONDS = 20;

    public function __construct(private readonly Repository $cache) {}

    /**
     * @throws UpdateProblem
     */
    public function check(): void
    {
        try {
            $this->remember(self::HOURS, now()->getTimestamp(), $this->ask()?->toArray());
        } catch (UpdateProblem $problem) {
            // Hasil terakhir yang berhasil tetap dipakai, termasuk versi baru yang sudah ditemukan.
            $this->remember(self::HOURS_AFTER_FAILURE, $this->known()['checked'] ?? null, $this->known()['release'] ?? null);

            throw $problem;
        }
    }

    public function isDue(): bool
    {
        return now()->getTimestamp() >= ($this->known()['next'] ?? 0);
    }

    public function checkedAt(): ?CarbonInterface
    {
        $time = $this->known()['checked'] ?? null;

        return $time === null ? null : Date::createFromTimestamp($time, config('app.timezone'));
    }

    /** Versi yang lebih baru daripada yang sedang berjalan. */
    public function newer(): ?Release
    {
        $data = $this->known()['release'] ?? null;
        $release = $data === null ? null : Release::fromArray($data);

        return $release?->isNewer() ? $release : null;
    }

    /**
     * @throws UpdateProblem
     */
    private function ask(): ?Release
    {
        try {
            $response = Http::withUserAgent('Chatbot')->connectTimeout(10)->timeout(self::SECONDS)->withoutRedirecting()->get(config('chat.updates.latest'));
        } catch (ConnectionException) {
            throw new UpdateProblem('GitHub tidak bisa dihubungi. Periksa sambungan internetnya.');
        }

        if ($response->status() !== 200) {
            throw new UpdateProblem(in_array($response->status(), [403, 429], true)
                ? 'GitHub sedang membatasi permintaan. Coba lagi satu jam lagi.'
                : "Versi terbaru gagal diperiksa (kode {$response->status()}). Coba lagi nanti.");
        }

        return Release::fromGitHub((array) $response->json());
    }

    /**
     * @param  ?array<string, mixed>  $release
     */
    private function remember(int $hours, ?int $checked, ?array $release): void
    {
        $this->cache->forever(self::KEY, ['checked' => $checked, 'next' => now()->addHours($hours)->getTimestamp(), 'release' => $release]);
    }

    /**
     * @return ?array{checked: ?int, next: int, release: ?array<string, mixed>}
     */
    private function known(): ?array
    {
        return $this->cache->get(self::KEY);
    }
}
