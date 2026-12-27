<?php

namespace App\Browser;

use App\Models\BrowserAction;
use App\Models\BrowserSite;
use App\Pc\CommandStatus;

/**
 * Mengerjakan tindakan di browser, dan mencatat hasilnya.
 */
class BrowserRunner
{
    /** Membuka jendela, memuat halaman, dan menunggunya tenang masing-masing punya batas waktu. */
    private const MAX_SECONDS = 120;

    public function __construct(private readonly BrowserProgram $program) {}

    /** Kerjakan tindakan yang disetujui pengguna. */
    public function run(BrowserAction $action): void
    {
        if (! $this->claim($action)) {
            return;
        }

        if ($action->asks === BrowserAction::ASKS_SITE) {
            BrowserSite::allow($action->conversation_id, (string) $action->site, $action->is_local);
        }

        $tab = null;

        try {
            $tab = $this->program->tab(
                $action->conversation_id,
                fn (string $url): bool => BrowserSite::allows($action->conversation_id, SiteAddress::host($url), $action->is_local),
                fn (): bool => BrowserAction::query()->whereKey($action->id)->where('status', CommandStatus::Running)->doesntExist(),
            );

            if ($action->asks === BrowserAction::ASKS_ACTION) {
                $this->ensureUnchanged($action, $tab);
                $tab->trust($this->isPublic(...));
            }
        } catch (BrowserProblem $exception) {
            $this->finish($action, CommandStatus::Failed, $exception->getMessage());
            $tab?->close();

            return;
        } catch (BrowserStopped) {
            $tab?->close();

            return;
        }

        try {
            $this->execute($action, $tab);
        } finally {
            $tab->close();
        }
    }

    /** Tabnya milik pemanggil, supaya beberapa tindakan dalam satu jawaban memakai sambungan yang sama. */
    public function execute(BrowserAction $action, BrowserTab $tab): void
    {
        try {
            $problem = $this->perform($action, $tab);
            $notes = array_filter([
                $problem,
                $tab->blocked() === null ? null : self::blocked($tab->blocked()),
                $tab->dialog() === null ? null : "Halamannya menampilkan pesan {$tab->dialog()}.",
            ]);
            $this->finish($action, $problem === null ? CommandStatus::Finished : CommandStatus::Failed, implode(' ', $notes) ?: null);
        } catch (BrowserStopped) {
            $this->finish($action, CommandStatus::Stopped);
        } catch (BrowserProblem $exception) {
            $this->finish($action, CommandStatus::Failed, $exception->getMessage());
        }
    }

    public static function blocked(string $url): string
    {
        return "Halamannya mau membuka {$url}, tetapi situs itu belum diizinkan, jadi ditahan. Kalau memang dibutuhkan, panggil buka_situs dengan alamat itu.";
    }

    /** Tindakan yang terhenti karena aplikasi atau PC mati ditandai, supaya jawabannya bisa dilanjutkan. */
    public function recover(string $conversationId): void
    {
        BrowserAction::query()->where('conversation_id', $conversationId)->where('status', CommandStatus::Running)
            ->where('started_at', '<', now()->subSeconds(self::MAX_SECONDS))
            ->update(['status' => CommandStatus::Interrupted, 'finished_at' => now()]);
    }

    /**
     * @return ?string masalahnya, kalau tidak berhasil
     *
     * @throws BrowserProblem|BrowserStopped
     */
    private function perform(BrowserAction $action, BrowserTab $tab): ?string
    {
        match ($action->kind) {
            ActionKind::Open => $this->open($action, $tab),
            ActionKind::Click => $tab->click($action->number()),
            ActionKind::Type => $tab->type($action->number(), $action->text()),
            ActionKind::Scroll => $tab->scroll(),
            ActionKind::Back => $tab->back(),
            ActionKind::Choose => null,
        };

        if ($action->sends()) {
            $tab->pressEnter($action->number());
        }

        return $action->kind === ActionKind::Choose && ! $tab->choose($action->number(), $action->text())
            ? "Pilihan \"{$action->text()}\" tidak ada. Pakai salah satu opsi yang tertulis di halaman."
            : null;
    }

    private function open(BrowserAction $action, BrowserTab $tab): void
    {
        $address = SiteAddress::from((string) $action->url);

        if (! $address->isPublic()) {
            throw new BrowserProblem('Nama situs ini mengarah ke PC ini atau jaringan rumah, jadi tidak bisa dibuka model.');
        }

        $tab->open($address->url);
    }

    /** Yang disetujui pengguna adalah tombol yang tampil di kartunya. Halamannya bisa berubah sejak itu. */
    private function ensureUnchanged(BrowserAction $action, BrowserTab $tab): void
    {
        if (! $action->kind->needsElement()) {
            return;
        }

        $element = $tab->find($action->number());

        if ([$element->url, $element->label, $element->target] !== [$action->url, (string) $action->label, $action->target]) {
            throw new BrowserProblem('Halamannya sudah berubah sejak tindakan ini disetujui, jadi tidak dikerjakan. Baca lagi halamannya.');
        }
    }

    private function isPublic(string $url): bool
    {
        try {
            return SiteAddress::from($url)->isPublic();
        } catch (BrowserProblem) {
            return false;
        }
    }

    /** Hanya satu permintaan yang bisa mengambil tindakan ini. */
    private function claim(BrowserAction $action): bool
    {
        $isClaimed = BrowserAction::query()->whereKey($action->id)->where('status', CommandStatus::Pending)
            ->update(['status' => CommandStatus::Running, 'started_at' => now()]) === 1;
        $action->refresh();

        return $isClaimed;
    }

    /** Kalau pengguna sudah menekan Stop, keadaannya tidak ditimpa. */
    private function finish(BrowserAction $action, CommandStatus $status, ?string $note = null): void
    {
        BrowserAction::query()->whereKey($action->id)->where('status', CommandStatus::Running)->update(['status' => $status, 'note' => $note, 'finished_at' => now()]);
        $action->refresh();
    }
}
