<?php

namespace App\Desktop;

use App\Models\DesktopAction;
use Illuminate\Contracts\Cache\Repository;

/**
 * Potongan gambar untuk tindakan yang belum dikerjakan. Hanya disimpan sementara, jadi tidak masuk riwayat atau cadangan.
 */
class PictureStore
{
    private const HOURS = 24;

    public function __construct(private readonly Repository $cache) {}

    /**
     * @param  string  $look  tampilan tempatnya, untuk memastikan belum berubah saat dikerjakan
     * @param  ?string  $cut  potongan PNG untuk kartunya
     */
    public function keep(DesktopAction $action, string $look, ?string $cut): void
    {
        $this->cache->put(self::key($action->id), ['look' => $look, 'cut' => $cut === null ? null : base64_encode($cut)], now()->addHours(self::HOURS));
    }

    public function look(DesktopAction $action): ?string
    {
        return $this->cache->get(self::key($action->id))['look'] ?? null;
    }

    public function cut(DesktopAction $action): ?string
    {
        $cut = $this->cache->get(self::key($action->id))['cut'] ?? null;

        return $cut === null ? null : (string) base64_decode($cut, true);
    }

    public function forget(int $actionId): void
    {
        $this->cache->forget(self::key($actionId));
    }

    private static function key(int $actionId): string
    {
        return "desktop.picture.{$actionId}";
    }
}
