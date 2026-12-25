<?php

namespace App\Http\Controllers;

use App\Files\PlanItemStatus;
use App\Files\PlanRunner;
use App\Files\PlanStore;
use App\Models\FilePlan;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class FilePlanController extends Controller
{
    public function run(Request $request, FilePlan $plan, PlanRunner $runner): Response
    {
        $available = $plan->items->where('status', PlanItemStatus::Pending)->modelKeys();

        $request->validate(
            ['items' => ['required', 'array'], 'items.*' => ['integer', 'distinct', Rule::in($available)]],
            ['items.required' => 'Pilih sedikitnya satu file.', 'items.*' => 'Rencana ini sudah berubah. Muat ulang halaman.'],
        );

        $this->finishEvenIfClosed();
        $runner->run($plan, array_map(intval(...), $request->array('items')));

        return response()->noContent();
    }

    public function decline(FilePlan $plan, PlanStore $plans): Response
    {
        $plans->decline($plan);

        return response()->noContent();
    }

    public function undo(FilePlan $plan, PlanRunner $runner): Response
    {
        $this->finishEvenIfClosed();
        $runner->undo($plan);

        return response()->noContent();
    }

    /** Rencana yang berhenti di tengah jalan sulit dipahami, jadi menutup tab tidak menghentikannya. */
    private function finishEvenIfClosed(): void
    {
        ignore_user_abort(true);
        set_time_limit(0);
    }
}
