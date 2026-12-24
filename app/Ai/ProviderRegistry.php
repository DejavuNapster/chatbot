<?php

namespace App\Ai;

use App\Models\Provider;
use Laravel\Ai\Ai;

class ProviderRegistry
{
    /**
     * Daftarkan provider dari database ke SDK, lalu kembalikan namanya untuk dipakai agent.
     */
    public function register(Provider $provider): string
    {
        $config = [
            'name' => $provider->sdkName(),
            'driver' => $provider->driver->value,
            'url' => $provider->baseUrl(),
            'key' => $provider->api_key ?? '',
        ];

        // OpenAI menyimpan setiap jawaban di servernya kalau ini tidak dimatikan.
        if ($provider->driver === ProviderDriver::OpenAi) {
            $config['store'] = false;
        }

        Ai::build($config);

        return $provider->sdkName();
    }
}
