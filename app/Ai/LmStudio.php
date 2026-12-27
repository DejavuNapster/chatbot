<?php

namespace App\Ai;

use App\Models\Provider;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Keterangan model yang hanya ada di alamat khusus LM Studio, di luar alamat yang sama dengan OpenAI.
 */
class LmStudio
{
    private const SECONDS = 3;

    /**
     * @return array<string, array{supports_images: ?bool, efforts: ?list<Effort>, context_window: ?int}> menurut nama modelnya. Kosong kalau servernya bukan LM Studio
     */
    public function models(Provider $provider): array
    {
        if ($provider->driver !== ProviderDriver::OpenAiCompatible || ! $provider->is_local) {
            return [];
        }

        try {
            $response = Http::acceptJson()->connectTimeout(1)->timeout(self::SECONDS)
                ->when(filled($provider->api_key), fn ($request) => $request->withToken($provider->api_key))
                ->get(preg_replace('~/v1$~', '', $provider->baseUrl()).'/api/v1/models');
        } catch (ConnectionException) {
            return [];
        }

        $models = $response->successful() ? $response->json('models') : null;

        return collect(is_array($models) ? $models : [])
            ->filter(fn (mixed $model): bool => is_array($model) && filled($model['key'] ?? null))
            ->mapWithKeys(fn (array $model): array => [$model['key'] => [
                'supports_images' => $model['capabilities']['vision'] ?? null,
                'efforts' => Effort::known($model['capabilities']['reasoning']['allowed_options'] ?? []),
                // Ukuran yang dipakai adalah yang sedang dimuat, bukan batas tertinggi modelnya.
                'context_window' => $model['loaded_instances'][0]['config']['context_length'] ?? null,
            ]])->all();
    }
}
