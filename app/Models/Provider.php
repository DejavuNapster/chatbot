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
 */
class Provider extends Model
{
    /** @use HasFactory<ProviderFactory> */
    use HasFactory;

    protected $fillable = ['name', 'driver', 'url', 'api_key', 'is_active'];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'driver' => ProviderDriver::class,
            'api_key' => 'encrypted',
            'is_active' => 'boolean',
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
     * Nama provider ini di dalam Laravel AI SDK. Nama ini juga tersimpan di `meta` setiap jawaban.
     */
    public function sdkName(): string
    {
        return 'provider-'.$this->id;
    }
}
