<?php

namespace App\Ai\Tools;

use App\Browser\BrowserProblem;
use App\Browser\BrowserStopped;
use App\Browser\InvalidBrowserAction;
use App\Desktop\DesktopProblem;
use App\Desktop\DesktopStopped;
use App\Desktop\InvalidDesktopAction;
use App\Files\InvalidPlan;
use App\Mcp\InvalidToolUse;
use App\Pc\InvalidCommand;
use App\Permissions\InvalidPermission;
use Laravel\Ai\Concerns\InteractsWithApprovals;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;

/**
 * Alat yang mengubah sesuatu di PC atau meminta izin. Alat ini hanya mengajukan usulan, lalu SDK menjeda jawabannya.
 * Usulannya dikerjakan setelah pengguna menekan Jalankan, dan alat ini tinggal melaporkan hasilnya.
 * Di mode Otomatis, sebagian rencana file langsung dikerjakan dan jawabannya tidak dijeda. Begitu juga alat dari server
 * yang ditandai Langsung jalan, dan langkah biasa di browser dan aplikasi.
 */
abstract class ProposalTool implements Approvable, Tool
{
    use InteractsWithApprovals;

    /** @var array<string, string> penjelasan untuk usulan yang salah, menurut panggilannya */
    private array $problems = [];

    abstract public function name(): string;

    /**
     * Periksa dan simpan usulannya, supaya tampil di bawah jawaban.
     *
     * @throws InvalidPlan|InvalidCommand|InvalidToolUse|InvalidPermission|InvalidBrowserAction|BrowserProblem|BrowserStopped|InvalidDesktopAction|DesktopProblem|DesktopStopped
     */
    abstract protected function propose(ToolCall $call, Request $request): void;

    abstract protected function isProposed(string $callId): bool;

    /** Salah kalau usulannya sudah dijalankan tanpa bertanya. */
    protected function awaitsUser(string $callId): bool
    {
        return true;
    }

    /** Hasil untuk model, atau kosong kalau tidak ada usulan dari panggilan ini. */
    abstract protected function report(string $callId): ?string;

    public function handle(Request $request): string
    {
        $callId = (string) $request->toolCallId();

        return $this->report($callId) ?? $this->problems[$callId] ?? 'Belum diajukan. Coba lagi.';
    }

    /**
     * SDK menanyakan ini saat model mengajukan usulan, dan sekali lagi saat jawabannya dilanjutkan.
     */
    protected function needsApproval(Request $request): bool
    {
        $callId = (string) $request->toolCallId();

        if ($this->isProposed($callId)) {
            return $this->awaitsUser($callId);
        }

        try {
            $this->propose(new ToolCall($callId, $this->name(), $request->all()), $request);
        } catch (InvalidPlan|InvalidCommand|InvalidToolUse|InvalidPermission|InvalidBrowserAction|BrowserProblem|InvalidDesktopAction|DesktopProblem $exception) {
            // Tidak dijeda, supaya model langsung menerima penjelasannya dan memperbaiki usulannya.
            $this->problems[$callId] = $exception->getMessage();

            return false;
        } catch (BrowserStopped|DesktopStopped) {
            $this->problems[$callId] = 'Pengguna menghentikan jawaban ini.';

            return false;
        }

        return $this->awaitsUser($callId);
    }
}
