<?php

namespace App\Desktop;

use Illuminate\Contracts\Cache\Repository;

/**
 * Nomor elemen di setiap percakapan. Nomor yang sudah diberikan ke model tidak pernah berpindah ke elemen lain.
 * Yang disimpan hanya nomor dari Windows, tanpa nama atau isinya.
 */
class ElementNumbers
{
    private const MAX_KEPT = 5_000;

    private const HOURS = 24;

    public function __construct(private readonly Repository $cache) {}

    public function apply(string $conversationId, WindowState $state, bool $canSee = false): WindowView
    {
        $key = self::key($conversationId);
        ['next' => $next, 'ids' => $ids] = $this->cache->get($key, ['next' => 1, 'ids' => []]);

        $view = WindowView::of($state, function (string $id) use (&$next, &$ids, $state): int {
            // Penanda dari gambar memuat tulisannya, jadi yang disimpan hanya sidiknya.
            return $ids["{$state->window->handle}/".(str_starts_with($id, 'gambar/') ? hash('xxh128', $id) : $id)] ??= $next++;
        }, $canSee);

        $this->cache->put($key, ['next' => $next, 'ids' => array_slice($ids, -self::MAX_KEPT, preserve_keys: true)], now()->addHours(self::HOURS));

        return $view;
    }

    public function forget(string $conversationId): void
    {
        $this->cache->forget(self::key($conversationId));
    }

    private static function key(string $conversationId): string
    {
        return "desktop.numbers.{$conversationId}";
    }
}
