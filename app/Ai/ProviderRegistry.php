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

        // Tanpa ini, server yang meniru OpenAI tidak melaporkan jumlah tokennya.
        if ($provider->driver === ProviderDriver::OpenAiCompatible) {
            $config['stream_options'] = ['include_usage' => true];
        }

        Ai::build($config);

        return $provider->sdkName();
    }
}
