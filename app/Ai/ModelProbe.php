<?php

namespace App\Ai;

use App\Models\Provider;
use App\Models\ProviderModel;
use App\Programs\AccountPrograms;
use App\Programs\ProgramPrompt;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Models\ConversationMessage;

use function Laravel\Ai\agent;

/**
 * Daftar model tetap bisa diambil walaupun kreditnya habis. Hanya pesan sungguhan yang membuktikan sebuah model bisa dipakai.
 */
class ModelProbe
{
    private const TIMEOUT = 60;

    private const INSTRUCTIONS = 'Jawab sesingkat mungkin.';

    private const MESSAGE = 'Balas dengan satu kata: siap';

    public function __construct(private readonly ProviderRegistry $registry, private readonly AccountPrograms $programs) {}

    /**
     * Kirim satu pesan pendek tanpa data pengguna. Kegagalannya dilempar sebagai exception.
     */
    public function try(ProviderModel $model): void
    {
        // PHP di Windows berhenti setelah 30 detik, padahal model yang berpikir bisa lebih lama.
        set_time_limit(180);

        if ($program = $this->programs->for($model->provider->driver)) {
            iterator_count($program->answer(self::INSTRUCTIONS, $model->model, ProgramPrompt::content([new UserMessage(self::MESSAGE)]), quietSeconds: self::TIMEOUT));

            return;
        }

        agent(instructions: self::INSTRUCTIONS)->prompt(
            self::MESSAGE,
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
