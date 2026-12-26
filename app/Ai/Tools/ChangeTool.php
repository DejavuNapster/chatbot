<?php

namespace App\Ai\Tools;

use App\Files\InvalidPlan;
use App\Files\PlanReport;
use App\Files\PlanRunner;
use App\Files\PlanStore;
use App\Files\TurnFiles;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;

/**
 * Alat yang mengubah file. Usulannya berupa rencana, yang nanti dijalankan PlanRunner.
 */
abstract class ChangeTool extends ProposalTool
{
    public function __construct(protected readonly TurnFiles $turn, private readonly PlanStore $plans, private readonly PlanRunner $runner) {}

    /**
     * @return list<array<string, mixed>> isi kolom untuk setiap item
     *
     * @throws InvalidPlan
     */
    abstract protected function arrange(Request $request): array;

    protected function propose(ToolCall $call, Request $request): void
    {
        $items = $this->arrange($request);
        $refused = $this->turn->refusedAmong($items);

        if ($refused !== []) {
            throw InvalidPlan::refused($refused);
        }

        $plan = $this->plans->propose($this->turn, $call, $items, $this->turn->mayRunNow($items));

        if ($plan->is_automatic) {
            $this->runner->runAll($plan);
        }

        $this->turn->addPlan($plan);
    }

    protected function awaitsUser(string $callId): bool
    {
        return ! $this->turn->plan($callId)->is_automatic;
    }

    protected function isProposed(string $callId): bool
    {
        return $this->turn->plan($callId) !== null;
    }

    protected function report(string $callId): ?string
    {
        $plan = $this->turn->takePlan($callId);

        return $plan === null ? null : PlanReport::for($plan);
    }
}
