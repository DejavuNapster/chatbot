<?php

namespace App\Models;

use App\Ai\Effort;
use App\Ai\ProviderDriver;
use Database\Factories\ProviderModelFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * @property int $id
 * @property int $provider_id
 * @property string $model
 * @property ?string $label
 * @property bool $supports_images
 * @property ?bool $supports_tools kosong berarti belum diketahui
 * @property bool $is_enabled
 * @property bool $is_default
 * @property ?Collection<int, Effort> $efforts tingkat effort menurut penyedianya. Yang bisa dipilih ada di choices()
 * @property ?int $context_window ukuran konteks dalam token. Kosong berarti belum diketahui
 * @property bool $is_extra model lama, yang tampil di bawah "Model lainnya"
 * @property ?Carbon $details_at kapan keterangan di atas terakhir diambil dari penyedia
 * @property Provider $provider
 */
class ProviderModel extends Model
{
    /** @use HasFactory<ProviderModelFactory> */
    use HasFactory;

    /** Varian Gemini langganan, yang tingkat effort-nya tertulis di nama modelnya. */
    private const VARIANT = '/^(.+)-(low|medium|high|xhigh)$/';

    protected $fillable = ['model', 'label', 'supports_images', 'supports_tools', 'is_enabled', 'efforts', 'context_window', 'is_extra', 'details_at'];

    protected function casts(): array
    {
        return [
            'supports_images' => 'boolean',
            'supports_tools' => 'boolean',
            'is_enabled' => 'boolean',
            'is_default' => 'boolean',
            'efforts' => AsEnumCollection::of(Effort::class),
            'context_window' => 'integer',
            'is_extra' => 'boolean',
            'details_at' => 'datetime',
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

    /**
     * Nama yang sama untuk semua varian, dan effort varian ini. Kosong kalau effort-nya tidak tertulis di nama modelnya.
     *
     * @return array{name: string, effort: Effort}|null
     */
    public function variant(): ?array
    {
        return $this->provider->driver === ProviderDriver::GeminiSubscription && blank($this->label) && preg_match(self::VARIANT, $this->model, $parts) === 1
            ? ['name' => Str::headline($parts[1]), 'effort' => Effort::from($parts[2])]
            : null;
    }

    /** Nama di obrolan, tanpa effort-nya. */
    public function shortName(): string
    {
        return $this->variant()['name'] ?? $this->displayName();
    }

    public function accepts(Effort $effort): bool
    {
        return in_array($effort, $this->choices(), true);
    }

    /**
     * Tingkat yang bisa dipilih pengguna.
     *
     * @return list<Effort>
     */
    public function choices(): array
    {
        return $this->onlyTogglesThinking()
            ? [Effort::Off, Effort::Low, Effort::Medium, Effort::High, Effort::Max]
            : $this->efforts?->all() ?? [];
    }

    public function onlyTogglesThinking(): bool
    {
        return $this->efforts?->contains(Effort::On) ?? false;
    }
}
