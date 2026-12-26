<?php

namespace App\Ai;

use App\Models\Provider;
use App\Models\ProviderModel;
use App\Programs\AccountPrograms;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ModelCatalog
{
    /** Model yang jelas bukan model obrolan. Tetap disimpan, tetapi tidak langsung diaktifkan. */
    private const NOT_CHAT = '/embed|whisper|tts|transcribe|dall-e|image|imagen|veo|sora|audio|realtime|moderation|rerank/i';

    public function __construct(private readonly AccountPrograms $programs, private readonly LmStudio $lmStudio) {}

    /**
     * Ambil daftar model langsung dari penyedia. Kemampuan yang tidak disebutkan penyedia bernilai null.
     *
     * @return list<array{model: string, supports_images: ?bool, supports_tools: ?bool, label?: ?string, efforts?: list<Effort>, context_window?: ?int, is_extra?: bool}>
     */
    public function fetch(Provider $provider): array
    {
        return match ($provider->driver) {
            ProviderDriver::Anthropic => $this->anthropic($provider),
            ProviderDriver::ClaudeSubscription, ProviderDriver::GeminiSubscription => $this->subscription($provider),
            ProviderDriver::Gemini => $this->gemini($provider),
            ProviderDriver::OpenAi, ProviderDriver::OpenAiCompatible => $this->openAi($provider),
        };
    }

    /**
     * @return array{added: int, marked: int}
     */
    public function sync(Provider $provider): array
    {
        return $this->store($provider, $this->fetch($provider));
    }

    /**
     * Simpan model yang belum ada. Pada model lama, dukungan gambar hanya bisa bertambah,
     * dan dukungan alat hanya diisi kalau belum diketahui.
     *
     * @param  list<array<string, mixed>>  $available  hasil dari fetch()
     * @return array{added: int, marked: int} jumlah model baru, dan jumlah model lama yang ditandai bisa membaca gambar
     */
    public function store(Provider $provider, array $available): array
    {
        $available = collect($available);
        $new = $available->whereNotIn('model', $provider->models()->pluck('model'));

        // Disimpan dengan satu perintah. SQLite menulis ke disk pada setiap perintah,
        // jadi ratusan model yang disimpan satu per satu melewati batas waktu PHP.
        $added = ProviderModel::query()->fillAndInsertOrIgnore($new->map(fn (array $details): array => [
            'provider_id' => $provider->id,
            'model' => $details['model'],
            'supports_tools' => $details['supports_tools'],
            ...$this->initialSettings($provider, $details['model'], $details['supports_images']),
        ])->values()->all());

        $marked = $provider->models()
            ->whereIn('model', $available->where('supports_images', true)->pluck('model'))
            ->where('supports_images', false)
            ->update(['supports_images' => true]);

        foreach ([true, false] as $supported) {
            $provider->models()
                ->whereIn('model', $available->where('supports_tools', '===', $supported)->pluck('model'))
                ->whereNull('supports_tools')
                ->update(['supports_tools' => $supported]);
        }

        $this->describe($provider, $available);
        $this->ensureDefault();

        return ['added' => $added, 'marked' => $marked];
    }

    /**
     * Lengkapi keterangan model yang sudah tersimpan: nama ringkas, effort, dan ukuran konteks.
     *
     * @param  Collection<int, array<string, mixed>>|null  $available  kosong kalau perlu diambil dulu
     */
    public function describe(Provider $provider, ?Collection $available = null): void
    {
        // LM Studio bisa hanya mendaftarkan model yang sedang dimuat, jadi yang lain dicari di alamat khususnya.
        $available = ($available ?? collect($this->fetch($provider)))->keyBy('model')->union($this->lmStudio->models($provider));

        // Disimpan sekaligus dengan alasan yang sama seperti di store().
        ProviderModel::query()->upsert($provider->models()->get()->map(function (ProviderModel $model) use ($available): array {
            $details = $available->get($model->model) ?? ['efforts' => $model->efforts?->all(), 'is_extra' => $model->is_extra];

            return [
                'provider_id' => $model->provider_id,
                'model' => $model->model,
                'label' => $model->label ?: ($details['label'] ?? null),
                'efforts' => json_encode($details['efforts'] ?? []),
                'context_window' => $details['context_window'] ?? $model->context_window,
                'is_extra' => $details['is_extra'] ?? false,
                'details_at' => now(),
            ];
        })->all(), ['provider_id', 'model'], ['label', 'efforts', 'context_window', 'is_extra', 'details_at']);
    }

    public function add(Provider $provider, string $model): ProviderModel
    {
        $record = $provider->models()->firstOrCreate(['model' => $model], $this->initialSettings($provider, $model));

        $this->ensureDefault();

        return $record;
    }

    /**
     * @return array{supports_images: bool, is_enabled: bool}
     */
    private function initialSettings(Provider $provider, string $model, ?bool $supportsImages = null): array
    {
        return [
            'supports_images' => $supportsImages ?? $provider->driver->supportsImagesByDefault(),
            'is_enabled' => preg_match(self::NOT_CHAT, $model) !== 1,
        ];
    }

    /**
     * Kalau tidak ada yang ditandai bawaan, tandai model yang memang sudah dipakai obrolan baru.
     * Model yang baru ditambahkan tidak boleh menggantikannya diam-diam, karena bisa jadi model online.
     */
    private function ensureDefault(): void
    {
        if (ProviderModel::query()->where('is_default', true)->doesntExist()) {
            ProviderModel::default()?->makeDefault();
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function openAi(Provider $provider): array
    {
        $request = $this->request($provider);

        if (filled($provider->api_key)) {
            $request->withToken($provider->api_key);
        }

        $local = $this->lmStudio->models($provider);

        return $request->get('models')->collect('data')
            ->filter(fn (array $model): bool => filled($model['id'] ?? null))
            ->unique('id')
            ->map(fn (array $model): array => [
                'model' => (string) $model['id'],
                'supports_images' => $this->reported($model['architecture']['input_modalities'] ?? null, 'image'),
                'supports_tools' => $this->reported($model['supported_parameters'] ?? null, 'tools'),
                'efforts' => $this->reported($model['supported_parameters'] ?? null, 'reasoning_effort') ? [Effort::Low, Effort::Medium, Effort::High] : [],
                'context_window' => is_int($model['context_length'] ?? null) ? $model['context_length'] : null,
                ...$local[$model['id']] ?? [],
            ])
            ->values()->all();
    }

    /**
     * OpenRouter menyebutkan kemampuan setiap model. Kebanyakan server lain tidak.
     */
    private function reported(mixed $abilities, string $ability): ?bool
    {
        return is_array($abilities) ? in_array($ability, $abilities, true) : null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function anthropic(Provider $provider): array
    {
        return $this->request($provider)
            ->withHeaders(['x-api-key' => $provider->api_key, 'anthropic-version' => '2023-06-01'])
            ->get('models', ['limit' => 1000])
            ->collect('data')->filter(fn (array $model): bool => filled($model['id'] ?? null))
            ->map(fn (array $model): array => [
                'model' => $model['id'],
                'supports_images' => null,
                'supports_tools' => null,
                'efforts' => Effort::known(array_keys(array_filter($model['capabilities']['effort'] ?? [], fn (mixed $level): bool => ($level['supported'] ?? false) === true))),
                'context_window' => $model['max_input_tokens'] ?? null,
            ])
            ->values()->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function gemini(Provider $provider): array
    {
        return $this->request($provider)
            ->withHeaders(['x-goog-api-key' => $provider->api_key])
            ->get('models', ['pageSize' => 1000])
            ->collect('models')
            ->filter(fn (array $model): bool => in_array('generateContent', $model['supportedGenerationMethods'] ?? [], true))
            ->map(fn (array $model): array => ['model' => Str::after($model['name'], 'models/'), 'supports_images' => null, 'supports_tools' => null, 'context_window' => $model['inputTokenLimit'] ?? null])
            ->values()->all();
    }

    /**
     * Semua model di langganan Claude dan Gemini bisa membaca gambar dan memakai alat.
     *
     * @return list<array<string, mixed>>
     */
    private function subscription(Provider $provider): array
    {
        return array_map(fn (array $model): array => [...$model, 'supports_images' => true, 'supports_tools' => true], $this->programs->for($provider->driver)->models());
    }

    private function request(Provider $provider): PendingRequest
    {
        return Http::baseUrl($provider->baseUrl())->acceptJson()->connectTimeout(5)->timeout(20)->throw();
    }
}
