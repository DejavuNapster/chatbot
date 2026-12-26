<?php

namespace App\Models;

use App\Ai\ProviderDriver;
use Database\Factories\ProviderFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property ProviderDriver $driver
 * @property ?string $url
 * @property ?string $api_key
 * @property bool $is_active
 * @property bool $is_local
 * @property ?list<array{period: string, remaining: float, resets_at: int}> $quota sisa kuota menurut laporan terakhir
 */
class Provider extends Model
{
    /** @use HasFactory<ProviderFactory> */
    use HasFactory;

    protected $fillable = ['name', 'driver', 'url', 'api_key', 'is_active', 'is_local', 'quota'];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'driver' => ProviderDriver::class,
            'api_key' => 'encrypted',
            'is_active' => 'boolean',
            'is_local' => 'boolean',
            'quota' => 'array',
        ];
    }

    /**
     * @return HasMany<ProviderModel, $this>
     */
    public function models(): HasMany
    {
        return $this->hasMany(ProviderModel::class)->orderBy('model');
    }

    public function baseUrl(): string
    {
        return rtrim($this->url ?: (string) $this->driver->defaultUrl(), '/');
    }

    /**
     * Alamat selain alamat resmi bisa milik perantara, yang tagihannya tidak ada di halaman penyedia.
     */
    public function billingUrl(): ?string
    {
        return $this->baseUrl() === $this->driver->defaultUrl() ? $this->driver->billingUrl() : null;
    }

    /**
     * Benar kalau alamat ini menunjuk ke PC tempat aplikasi berjalan.
     */
    public static function runsOnThisComputer(?string $url): bool
    {
        return in_array(strtolower((string) parse_url((string) $url, PHP_URL_HOST)), ['localhost', '127.0.0.1', '[::1]'], true);
    }

    /**
     * Nama provider ini di dalam Laravel AI SDK. Nama ini juga tersimpan di `meta` setiap jawaban.
     */
    public function sdkName(): string
    {
        return 'provider-'.$this->id;
    }
}
