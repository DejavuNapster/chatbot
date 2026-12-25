<?php

namespace Tests\Concerns;

use App\Files\PlanBuilder;
use App\Files\PlanStore;
use App\Files\TurnFiles;
use App\Models\FilePlan;
use App\Models\FilePlanItem;
use Laravel\Ai\Responses\Data\ToolCall;

trait MakesPlans
{
    /**
     * @param  list<array<string, string>>  $steps
     */
    protected function plan(array $steps): FilePlan
    {
        $turn = TurnFiles::for($this->pendingTurn());

        return $this->propose($turn, app(PlanBuilder::class, ['turn' => $turn])->arrange($steps));
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    protected function propose(TurnFiles $turn, array $items): FilePlan
    {
        return app(PlanStore::class)->propose($turn, new ToolCall('panggilan-1', 'ajukan_perubahan', ['langkah' => []]), $items);
    }

    /**
     * Setujui rencana, seperti menekan Jalankan.
     *
     * @param  list<string>  $except  jalur yang centangnya dilepas
     */
    protected function approve(FilePlan $plan, array $except = []): FilePlan
    {
        $chosen = $plan->items->where('status.value', 'pending')->reject(fn (FilePlanItem $item): bool => in_array($item->source, $except, true));
        $this->postJson("/file-plans/{$plan->id}/run", ['items' => $chosen->modelKeys()])->assertNoContent();

        return $plan->refresh();
    }

    /**
     * @return list<string> keadaan setiap item, misalnya "skipped: tidak dipilih"
     */
    protected function outcomes(FilePlan $plan): array
    {
        return $plan->refresh()->items->map(fn (FilePlanItem $item): string => $item->status->value.($item->note === null ? '' : ": {$item->note}"))->all();
    }
}
