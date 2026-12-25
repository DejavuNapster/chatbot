<?php

namespace App\Ai\Tools;

use App\Files\InvalidPlan;
use App\Files\PlanReport;
use App\Files\PlanStore;
use App\Files\TurnFiles;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;

/**
 * Alat yang mengubah file. Alat ini hanya menyusun rencana, lalu SDK menjeda jawabannya.
 * Filenya diubah oleh PlanRunner setelah pengguna menekan Jalankan, dan alat ini tinggal melaporkan hasilnya.
 */
abstract class ProposalTool implements Approvable, Tool
{
    use InteractsWithApprovals;

    /** @var array<string, string> penjelasan untuk rencana yang salah, menurut panggilannya */
    private array $problems = [];

    public function __construct(protected readonly TurnFiles $turn, private readonly PlanStore $plans) {}

    /**
     * @return list<array<string, mixed>> isi kolom untuk setiap item
     *
     * @throws InvalidPlan
     */
    abstract protected function arrange(Request $request): array;

    abstract public function name(): string;

    public function handle(Request $request): string
    {
        $callId = (string) $request->toolCallId();
        $plan = $this->turn->takePlan($callId);

        return $plan === null ? $this->problems[$callId] ?? 'Belum diajukan. Coba lagi.' : PlanReport::for($plan);
    }

    /**
     * SDK menanyakan ini saat model mengajukan rencana, dan sekali lagi saat jawabannya dilanjutkan.
     */
    protected function needsApproval(Request $request): bool
    {
        $callId = (string) $request->toolCallId();

        if ($this->turn->plan($callId) !== null) {
            return true;
        }

        try {
            $items = $this->arrange($request);
            $refused = $this->turn->refusedAmong($items);

            if ($refused !== []) {
                throw InvalidPlan::refused($refused);
            }

            $this->turn->addPlan($this->plans->propose($this->turn, new ToolCall($callId, $this->name(), $request->all()), $items));
        } catch (InvalidPlan $exception) {
            // Tidak dijeda, supaya model langsung menerima penjelasannya dan memperbaiki rencananya.
            $this->problems[$callId] = $exception->getMessage();

            return false;
        }

        return true;
    }
}
