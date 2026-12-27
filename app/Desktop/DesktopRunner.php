<?php

namespace App\Desktop;

use App\Models\DesktopAction;
use App\Models\DesktopApp;
use App\Pc\CommandStatus;

/**
 * Mengerjakan tindakan di jendela aplikasi, dan mencatat hasilnya.
 */
class DesktopRunner
{
    /** Membuka aplikasi paling lama 20 detik, ditambah menunggu giliran memakai layar. */
    private const MAX_SECONDS = 120;

    public function __construct(private readonly Desktop $desktop, private readonly PictureStore $pictures) {}

    /** Kerjakan tindakan yang disetujui pengguna. */
    public function run(DesktopAction $action): void
    {
        if (! $this->claim($action)) {
            return;
        }

        if ($action->asks === DesktopAction::ASKS_APP) {
            DesktopApp::allow($action->conversation_id, $action->app, $action->app_name, $action->is_local);
        } elseif (! DesktopApp::allows($action->conversation_id, $action->app, $action->is_local)) {
            $this->finish($action, CommandStatus::Failed, ['note' => 'Izin untuk aplikasi ini sudah dicabut.']);

            return;
        }

        $this->execute($action);
    }

    /**
     * @param  ?PictureUse  $picture  untuk jendela sesudahnya. Kosong kalau jendelanya akan dibaca lagi nanti
     * @return ?WindowState jendelanya sesudah dikerjakan, atau kosong kalau tidak berhasil atau tertutup
     */
    public function execute(DesktopAction $action, ?PictureUse $picture = null): ?WindowState
    {
        try {
            $state = $action->kind === DesktopKind::Open ? $this->open($action, $picture) : $this->desktop->act($action->appWindow(), $action->kind, $action->target, $this->details($action), $picture);
        } catch (DesktopProblem $exception) {
            $this->finish($action, CommandStatus::Failed, ['note' => $exception->getMessage()]);

            return null;
        }

        $this->finish($action, CommandStatus::Finished, $state === null ? ['handle' => 0] : ['app' => $state->window->key, 'handle' => $state->window->handle, 'window' => $state->window->title]);

        return $action->status === CommandStatus::Finished ? $state : null;
    }

    /** Tindakan yang terhenti karena aplikasi atau PC mati ditandai, supaya jawabannya bisa dilanjutkan. */
    public function recover(string $conversationId): void
    {
        DesktopAction::query()->where('conversation_id', $conversationId)->where('status', CommandStatus::Running)
            ->where('started_at', '<', now()->subSeconds(self::MAX_SECONDS))
            ->update(['status' => CommandStatus::Interrupted, 'finished_at' => now()]);
    }

    /**
     * @throws DesktopProblem
     */
    private function open(DesktopAction $action, ?PictureUse $picture): WindowState
    {
        $state = $this->desktop->open($action->appWindow(), $picture);

        if ($state->window->key !== $action->app) {
            // Program pembukanya punya nama file sendiri, sedangkan yang disetujui pengguna adalah aplikasinya.
            DesktopApp::allow($action->conversation_id, $state->window->key, $action->app_name, $action->is_local);
        }

        return $state;
    }

    /**
     * @return array{text?: string, enter?: bool, keys?: string, look?: string}
     *
     * @throws DesktopProblem
     */
    private function details(DesktopAction $action): array
    {
        // Tanpa tampilan yang dulu dibaca, tempat itu tidak bisa dipastikan masih sama.
        $look = $action->isOnPicture() ? ['look' => $this->pictures->look($action) ?? throw DesktopProblem::reported('changed')] : [];

        return $look + match ($action->kind) {
            DesktopKind::Type => ['text' => $action->text(), 'enter' => $action->sends()],
            DesktopKind::Choose, DesktopKind::Scroll => ['text' => $action->text()],
            DesktopKind::Shortcut => ['keys' => KeyCombo::from($action->text())->keys],
            default => [],
        };
    }

    /** Hanya satu permintaan yang bisa mengambil tindakan ini. */
    private function claim(DesktopAction $action): bool
    {
        $isClaimed = DesktopAction::query()->whereKey($action->id)->where('status', CommandStatus::Pending)
            ->update(['status' => CommandStatus::Running, 'started_at' => now()]) === 1;
        $action->refresh();

        return $isClaimed;
    }

    /**
     * Kalau pengguna sudah menekan Stop, keadaannya tidak ditimpa.
     *
     * @param  array<string, mixed>  $changes
     */
    private function finish(DesktopAction $action, CommandStatus $status, array $changes = []): void
    {
        DesktopAction::query()->whereKey($action->id)->where('status', CommandStatus::Running)->update([...$changes, 'status' => $status, 'finished_at' => now()]);
        $this->pictures->forget($action->id);
        $action->refresh();
    }
}
