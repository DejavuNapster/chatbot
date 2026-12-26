<?php

namespace App\Files;

use App\Models\FilePlan;
use App\Models\FilePlanItem;
use Illuminate\Support\Collection;

/**
 * Hasil sebuah rencana, sebagai jawaban atas panggilan alat dari model.
 */
class PlanReport
{
    private const MAX_PROBLEMS = 20;

    public static function for(FilePlan $plan): string
    {
        if ($plan->status === PlanStatus::Declined) {
            return 'Pengguna menolak rencana ini. Tidak ada yang diubah. Jangan mengajukannya lagi kecuali diminta.';
        }

        if ($plan->status === PlanStatus::Cancelled) {
            return 'Rencana ini tidak jadi dijalankan. Tidak ada yang diubah.';
        }

        [$unwanted, $others] = $plan->items->partition(fn (FilePlanItem $item): bool => $item->note === FilePlanItem::NOT_CHOSEN);

        $problems = $others->whereNotNull('note')
            ->map(fn (FilePlanItem $item): string => '- '.self::outcome($plan, $item).': '.($item->source ?? $item->target)." ({$item->note})");

        return implode("\n", [
            match (true) {
                $plan->status === PlanStatus::Undone => ($plan->is_automatic ? 'Rencana ini dijalankan otomatis' : 'Pengguna menjalankan rencana ini').', lalu '.($plan->is_automatic ? 'pengguna ' : '').'mengurungkannya',
                $plan->items->every(fn (FilePlanItem $item): bool => $item->status === PlanItemStatus::Done) => $plan->is_automatic ? 'Rencana ini langsung dijalankan tanpa ditanyakan, karena pengguna memilih mode Otomatis' : 'Pengguna menyetujui rencana ini, dan sudah dijalankan',
                default => 'Rencana ini hanya dijalankan sebagian, jadi jangan bilang semuanya sudah dikerjakan',
            }.': '.self::counts($plan).'.',
            ...$problems->take(self::MAX_PROBLEMS),
            ...$problems->count() > self::MAX_PROBLEMS ? ['- dan '.($problems->count() - self::MAX_PROBLEMS).' lainnya'] : [],
            // Tanpa kalimat ini, model langsung mengajukan lagi file yang sengaja dilewati pengguna.
            ...$unwanted->isEmpty() ? [] : ['Pengguna sengaja tidak memilih: '.self::names($unwanted).'. Biarkan apa adanya, dan jangan mengajukannya lagi kecuali diminta.'],
        ]);
    }

    /**
     * @param  Collection<int, FilePlanItem>  $items
     */
    private static function names(Collection $items): string
    {
        $hidden = $items->count() - self::MAX_PROBLEMS;

        return $items->take(self::MAX_PROBLEMS)->map(fn (FilePlanItem $item): string => $item->source ?? $item->target)->implode(', ')
            .($hidden > 0 ? ", dan {$hidden} lainnya" : '');
    }

    private static function counts(FilePlan $plan): string
    {
        return $plan->items->countBy(fn (FilePlanItem $item): string => self::outcome($plan, $item))
            ->map(fn (int $count, string $outcome): string => "{$count} {$outcome}")
            ->implode(', ');
    }

    private static function outcome(FilePlan $plan, FilePlanItem $item): string
    {
        return match ($item->status) {
            PlanItemStatus::Done => $plan->status === PlanStatus::Undone ? 'tidak bisa dikembalikan' : 'berhasil',
            PlanItemStatus::Undone => 'diurungkan',
            PlanItemStatus::Skipped => 'dilewati',
            PlanItemStatus::Failed => 'gagal',
            PlanItemStatus::Blocked => 'tidak bisa dijalankan',
            PlanItemStatus::Pending => 'belum selesai',
        };
    }
}
