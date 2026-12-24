<?php

namespace App\Ai;

use App\Models\Provider;
use App\Models\ProviderModel;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ModelCatalog
{
    /** Model yang jelas bukan model obrolan. Tetap disimpan, tetapi tidak langsung diaktifkan. */
    private const NOT_CHAT = '/embed|whisper|tts|transcribe|dall-e|image|imagen|veo|sora|audio|realtime|moderation|rerank/i';

    /**
     * Ambil daftar ID model langsung dari penyedia.
     *
     * @return list<string>
     */
    public function fetch(Provider $provider): array
    {
        return match ($provider->driver) {
            ProviderDriver::Anthropic => $this->anthropic($provider),
            ProviderDriver::Gemini => $this->gemini($provider),
            ProviderDriver::OpenAi, ProviderDriver::OpenAiCompatible => $this->openAi($provider),
        };
    }

    /**
     * Simpan model yang belum ada. Model lama dan pengaturannya tidak diubah.
     *
     * @return int jumlah model baru
     */
    public function sync(Provider $provider): int
    {
        $new = array_diff($this->fetch($provider), $provider->models()->pluck('model')->all());

        foreach ($new as $model) {
            $this->add($provider, $model);
        }

        return count($new);
    }

    public function add(Provider $provider, string $model): ProviderModel
    {
        $record = $provider->models()->firstOrCreate(['model' => $model], [
            'supports_images' => $provider->driver->supportsImagesByDefault(),
            'is_enabled' => preg_match(self::NOT_CHAT, $model) !== 1,
        ]);

        if ($record->is_enabled && ProviderModel::query()->where('is_default', true)->doesntExist()) {
            $record->makeDefault();
        }

        return $record;
    }

    /**
     * @return list<string>
     */
    private function openAi(Provider $provider): array
    {
        $request = $this->request($provider);

        if (filled($provider->api_key)) {
            $request->withToken($provider->api_key);
        }

        return $request->get('models')->collect('data')->pluck('id')->filter()->unique()->values()->all();
    }

    /**
     * @return list<string>
     */
    private function anthropic(Provider $provider): array
    {
        return $this->request($provider)
            ->withHeaders(['x-api-key' => $provider->api_key, 'anthropic-version' => '2023-06-01'])
            ->get('models', ['limit' => 1000])
            ->collect('data')->pluck('id')->filter()->values()->all();
    }

    /**
     * @return list<string>
     */
    private function gemini(Provider $provider): array
    {
        return $this->request($provider)
            ->withHeaders(['x-goog-api-key' => $provider->api_key])
            ->get('models', ['pageSize' => 1000])
            ->collect('models')
            ->filter(fn (array $model): bool => in_array('generateContent', $model['supportedGenerationMethods'] ?? [], true))
            ->map(fn (array $model): string => Str::after($model['name'], 'models/'))
            ->values()->all();
    }

    private function request(Provider $provider): PendingRequest
    {
        return Http::baseUrl($provider->baseUrl())->acceptJson()->connectTimeout(5)->timeout(20)->throw();
    }
}
