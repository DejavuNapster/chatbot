<?php

namespace App\Models;

use Database\Factories\ProviderModelFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * @property int $id
 * @property int $provider_id
 * @property string $model
 * @property ?string $label
 * @property bool $supports_images
 * @property ?bool $supports_tools kosong berarti belum diketahui
 * @property bool $is_enabled
 * @property bool $is_default
 * @property Provider $provider
 */
class ProviderModel extends Model
{
    /** @use HasFactory<ProviderModelFactory> */
    use HasFactory;

    protected $fillable = ['model', 'label', 'supports_images', 'supports_tools', 'is_enabled'];

    protected function casts(): array
    {
        return [
            'supports_images' => 'boolean',
            'supports_tools' => 'boolean',
            'is_enabled' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Provider, $this>
     */
    public function provider(): BelongsTo
    {
        return $this->belongsTo(Provider::class);
    }

    /**
     * Model yang boleh dipilih di obrolan.
     *
     * @param  Builder<ProviderModel>  $query
     */
    public function scopeUsable(Builder $query): void
    {
        $query->where('is_enabled', true)
            ->whereHas('provider', fn (Builder $provider) => $provider->where('is_active', true));
    }

    public static function default(): ?self
    {
        return self::usable()->orderByDesc('is_default')->orderBy('id')->first();
    }

    /**
     * Model yang menulis sebuah jawaban, kalau masih bisa dipakai.
     *
     * @param  array<string, mixed>|null  $meta  catatan pada jawabannya
     */
    public static function thatAnswered(?array $meta): ?self
    {
        return preg_match('/^provider-(\d+)$/', $meta['provider'] ?? '', $match) === 1
            ? self::usable()->with('provider')->where('provider_id', $match[1])->where('model', $meta['model'] ?? '')->first()
            : null;
    }

    public function makeDefault(): void
    {
        DB::transaction(function (): void {
            self::query()->where('is_default', true)->update(['is_default' => false]);
            $this->forceFill(['is_default' => true, 'is_enabled' => true])->save();
        });
    }

    public function canUseTools(): bool
    {
        return $this->supports_tools ?? true;
    }

    public function displayName(): string
    {
        return $this->label ?: $this->model;
    }
}
