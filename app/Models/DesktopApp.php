<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Aplikasi yang diizinkan pengguna di satu percakapan, termasuk menangkap jendelanya.
 *
 * @property int $id
 * @property string $conversation_id
 * @property string $app nama paket atau nama file programnya
 * @property string $name
 * @property bool $for_online isinya juga boleh dikirim ke model online
 */
class DesktopApp extends Model
{
    protected $fillable = ['conversation_id', 'app', 'name', 'for_online'];

    protected function casts(): array
    {
        return ['for_online' => 'boolean'];
    }

    public static function allows(string $conversationId, string $app, bool $isLocal): bool
    {
        return self::query()->where('conversation_id', $conversationId)->where('app', $app)
            ->when(! $isLocal, fn (Builder $query) => $query->where('for_online', true))->exists();
    }

    /** Izin yang sudah lebih luas tidak dipersempit oleh model lokal. */
    public static function allow(string $conversationId, string $app, string $name, bool $isLocal): void
    {
        $record = self::query()->firstOrNew(['conversation_id' => $conversationId, 'app' => $app]);
        $record->fill(['name' => $name, 'for_online' => $record->for_online || ! $isLocal])->save();
    }

    /**
     * @return list<array{id: int, name: string, for_online: bool}>
     */
    public static function summaries(string $conversationId): array
    {
        return self::query()->where('conversation_id', $conversationId)->orderBy('name')->get(['id', 'name', 'for_online'])->toArray();
    }
}
