<?php

namespace App\Ai;

use App\Models\Provider;
use App\Models\ProviderModel;
use Laravel\Ai\Models\ConversationMessage;

use function Laravel\Ai\agent;

/**
 * Daftar model tetap bisa diambil walaupun kreditnya habis. Hanya pesan sungguhan yang membuktikan sebuah model bisa dipakai.
 */
class ModelProbe
{
    private const TIMEOUT = 60;

    public function __construct(private readonly ProviderRegistry $registry) {}

    /**
     * Kirim satu pesan pendek tanpa data pengguna. Kegagalannya dilempar sebagai exception.
     */
    public function try(ProviderModel $model): void
    {
        // PHP di Windows berhenti setelah 30 detik, padahal model yang berpikir bisa lebih lama.
        set_time_limit(180);

        agent(instructions: 'Jawab sesingkat mungkin.')->prompt(
            'Balas dengan satu kata: siap',
            provider: $this->registry->register($model->provider),
            model: $model->model,
            timeout: self::TIMEOUT,
        );
    }

    /**
     * Model yang paling mungkin dipakai pengguna: model bawaan, yang terakhir menjawab, lalu yang pertama aktif.
     */
    public function candidate(Provider $provider): ?ProviderModel
    {
        $enabled = $provider->models()->where('is_enabled', true)->get();

        $lastUsed = ConversationMessage::query()
            ->where('role', 'assistant')
            ->where('meta->provider', $provider->sdkName())
            ->orderByDesc('id')
            ->first()?->meta['model'] ?? null;

        return $enabled->firstWhere('is_default', true) ?? $enabled->firstWhere('model', $lastUsed) ?? $enabled->first();
    }
}
