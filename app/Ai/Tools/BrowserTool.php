<?php

namespace App\Ai\Tools;

use App\Browser\ActionKind;
use App\Browser\BrowserProblem;
use App\Browser\BrowserReport;
use App\Browser\BrowserRunner;
use App\Browser\BrowserStopped;
use App\Browser\InvalidBrowserAction;
use App\Browser\TurnBrowser;
use App\Models\BrowserAction;
use App\Pc\CommandStatus;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;

/**
 * Alat yang memakai browser. Situs baru dan tindakan penting menunggu pengguna, sisanya langsung dikerjakan.
 */
abstract class BrowserTool extends ProposalTool
{
    public function __construct(protected readonly TurnBrowser $turn, private readonly BrowserRunner $runner) {}

    /**
     * Periksa permintaannya dan tentukan apakah pengguna harus ditanya.
     *
     * @throws InvalidBrowserAction|BrowserProblem|BrowserStopped
     */
    abstract protected function draft(Request $request): BrowserAction;

    protected function propose(ToolCall $call, Request $request): void
    {
        throw_if($this->turn->isWaiting(), InvalidBrowserAction::class, 'Belum dikerjakan, karena tindakan sebelumnya masih menunggu keputusan pengguna.');

        $action = $this->draft($request);
        throw_if($this->turn->wasRefused($action), InvalidBrowserAction::class, 'Belum diajukan, karena pengguna baru saja menolaknya. Jangan mengajukannya lagi. Kalau tidak ada cara lain, selesaikan jawabanmu sekarang.');

        $isDirect = $action->asks === null;
        $action->fill([
            'conversation_id' => $this->turn->files->conversationId,
            'tool_call_id' => $call->id,
            'arguments' => $call->arguments,
            'is_local' => $this->turn->files->isLocal,
            'status' => $isDirect ? CommandStatus::Running : CommandStatus::Pending,
            'started_at' => $isDirect ? now() : null,
        ])->save();
        $this->turn->add($action);
        $this->turn->files->touchTool(false);

        if ($isDirect) {
            $this->runner->execute($action, $this->turn->tab());
        }
    }

    protected function isProposed(string $callId): bool
    {
        return $this->turn->has($callId);
    }

    protected function awaitsUser(string $callId): bool
    {
        return $this->turn->find($callId)?->asks !== null;
    }

    protected function report(string $callId): ?string
    {
        $action = $this->turn->take($callId);

        if ($action === null) {
            return null;
        }

        $hasPage = $action->status === CommandStatus::Finished || ($action->status === CommandStatus::Failed && $action->kind !== ActionKind::Open);

        return BrowserReport::for($action).($hasPage ? "\n".$this->page($action) : '');
    }

    /** Halamannya dibaca saat dilaporkan, jadi model selalu menerima keadaan yang terbaru. */
    private function page(BrowserAction $action): string
    {
        try {
            $blocked = $action->kind === ActionKind::Click ? $this->turn->followOpened() : null;

            return ($blocked === null ? '' : BrowserRunner::blocked($blocked)."\n").$this->turn->describe($action->kind !== ActionKind::Open);
        } catch (BrowserProblem|InvalidBrowserAction $exception) {
            return $exception->getMessage();
        } catch (BrowserStopped) {
            return 'Pengguna menghentikan jawaban ini.';
        }
    }
}
