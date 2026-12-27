<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Situs yang diizinkan pengguna di satu percakapan.
 *
 * @property int $id
 * @property string $conversation_id
 * @property string $site
 * @property bool $for_online isinya juga boleh dikirim ke model online
 */
class BrowserSite extends Model
{
    protected $fillable = ['conversation_id', 'site', 'for_online'];

    protected function casts(): array
    {
        return ['for_online' => 'boolean'];
    }

    public static function allows(string $conversationId, ?string $site, bool $isLocal): bool
    {
        return $site !== null && self::query()->where('conversation_id', $conversationId)->where('site', $site)
            ->when(! $isLocal, fn (Builder $query) => $query->where('for_online', true))->exists();
    }

    /** Izin yang sudah lebih luas tidak dipersempit oleh model lokal. */
    public static function allow(string $conversationId, string $site, bool $isLocal): void
    {
        $record = self::query()->firstOrNew(['conversation_id' => $conversationId, 'site' => $site]);
        $record->fill(['for_online' => $record->for_online || ! $isLocal])->save();
    }

    /**
     * @return list<array{id: int, site: string, for_online: bool}>
     */
    public static function summaries(string $conversationId): array
    {
        return self::query()->where('conversation_id', $conversationId)->orderBy('site')->get(['id', 'site', 'for_online'])->toArray();
    }
}
