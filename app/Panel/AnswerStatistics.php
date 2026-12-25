<?php

namespace App\Panel;

use Illuminate\Database\Eloquent\Builder;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\ConversationMessage;

/**
 * Jumlah jawaban selama 30 hari terakhir, dari percakapan yang masih ada.
 */
class AnswerStatistics
{
    private const DAYS = 30;

    /**
     * @return list<array{date: string, answers: int}> termasuk hari tanpa jawaban, urut dari yang terlama
     */
    public function perDay(): array
    {
        $counts = $this->answers()->selectRaw('date(created_at) as day, count(*) as total')->groupBy('day')->toBase()->pluck('total', 'day');

        return collect(range(self::DAYS - 1, 0))
            ->map(fn (int $daysAgo): string => today()->subDays($daysAgo)->toDateString())
            ->map(fn (string $date): array => ['date' => $date, 'answers' => (int) $counts->get($date, 0)])
            ->all();
    }

    /**
     * @return list<array{name: string, answers: int}> urut dari yang paling sering dipakai
     */
    public function perModel(): array
    {
        return $this->answers()->selectRaw("json_extract(meta, '$.model') as name, count(*) as total")
            ->groupBy('name')->orderByDesc('total')->orderBy('name')->toBase()->get()
            ->map(fn (object $row): array => ['name' => $row->name ?? 'Tidak diketahui', 'answers' => (int) $row->total])
            ->all();
    }

    /**
     * @return Builder<ConversationMessage>
     */
    private function answers(): Builder
    {
        return ConversationMessage::query()
            ->where('role', 'assistant')
            ->where('status', MessageStatus::Completed)
            ->where('created_at', '>=', today()->subDays(self::DAYS - 1));
    }
}
