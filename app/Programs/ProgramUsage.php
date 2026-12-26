<?php

namespace App\Programs;

use App\Models\ProviderModel;

/**
 * Pemakaian menurut laporan program resminya, sejauh yang sempat dilaporkan.
 */
final readonly class ProgramUsage
{
    /**
     * @param  ?int  $inputTokens  token yang dibaca model di langkah pertama. Langkah berikutnya memuat hasil alat, yang tidak ikut di riwayat
     * @param  ?int  $contextWindow  ukuran konteks modelnya
     * @param  ?list<array{period: string, remaining: float, resets_at: int}>  $quota
     */
    public function __construct(public ?int $inputTokens = null, public ?int $contextWindow = null, public ?array $quota = null) {}

    /** Simpan yang masih berguna setelah jawaban ini selesai. */
    public function saveTo(ProviderModel $model): void
    {
        if ($this->contextWindow !== null) {
            $model->update(['context_window' => $this->contextWindow]);
        }

        if ($this->quota !== null) {
            $model->provider->update(['quota' => $this->quota]);
        }
    }
}
