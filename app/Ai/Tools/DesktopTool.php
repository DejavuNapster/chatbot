<?php

namespace App\Ai\Tools;

use App\Desktop\DesktopKind;
use App\Desktop\DesktopProblem;
use App\Desktop\DesktopReport;
use App\Desktop\DesktopRunner;
use App\Desktop\DesktopStopped;
use App\Desktop\InvalidDesktopAction;
use App\Desktop\PictureStore;
use App\Desktop\TurnDesktop;
use App\Models\DesktopAction;
use App\Pc\CommandStatus;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;

/**
 * Alat yang memakai aplikasi di PC. Aplikasi baru dan tindakan penting menunggu pengguna, sisanya langsung dikerjakan.
 */
abstract class DesktopTool extends ProposalTool
{
    public function __construct(protected readonly TurnDesktop $turn, private readonly DesktopRunner $runner, private readonly PictureStore $pictures) {}

    /**
     * Periksa permintaannya dan tentukan apakah pengguna harus ditanya.
     *
     * @throws InvalidDesktopAction|DesktopProblem|DesktopStopped
     */
    abstract protected function draft(Request $request): DesktopAction;

    protected function propose(ToolCall $call, Request $request): void
    {
        throw_if($this->turn->isWaiting(), InvalidDesktopAction::class, 'Belum dikerjakan, karena tindakan sebelumnya masih menunggu keputusan pengguna.');
        $this->turn->ensureRunning();

        $action = $this->draft($request);
        throw_if($this->turn->wasRefused($action), InvalidDesktopAction::class, 'Belum diajukan, karena pengguna baru saja menolaknya. Jangan mengajukannya lagi. Kalau tidak ada cara lain, selesaikan jawabanmu sekarang.');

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

        if ($action->isOnPicture()) {
            $element = $this->turn->view()->elements[$action->number()];
            $this->pictures->keep($action, $element->look, $isDirect ? null : $this->turn->cutAround($element));
        }

        $this->turn->files->touchTool(false);

        if ($isDirect) {
            $this->turn->show($this->runner->execute($action, $this->turn->pictureUse($action->handle)));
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

        $hasWindow = ($action->status === CommandStatus::Finished && $action->handle !== 0) || ($action->status === CommandStatus::Failed && $action->kind !== DesktopKind::Open);

        return DesktopReport::for($action).($hasWindow ? "\n".$this->window($action) : '');
    }

    private function window(DesktopAction $action): string
    {
        try {
            return $this->turn->describe($action->kind !== DesktopKind::Open);
        } catch (DesktopProblem|InvalidDesktopAction $exception) {
            return $exception->getMessage();
        } catch (DesktopStopped) {
            return 'Pengguna menghentikan jawaban ini.';
        }
    }
}
