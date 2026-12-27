<?php

namespace App\Browser;

use App\Chat\PendingTurn;
use App\Chat\TurnRegistry;
use App\Files\TurnFiles;
use App\Models\BrowserAction;
use App\Models\BrowserSite;
use App\Models\Setting;
use App\Pc\CommandStatus;

/**
 * Keadaan browser selama satu giliran: apakah boleh dipakai model ini, dan apa saja yang sudah dikerjakannya.
 */
class TurnBrowser
{
    /** @var array<string, BrowserAction> tindakan di jawaban ini, menurut panggilannya */
    private array $actions = [];

    /** @var list<string> tindakan yang ditolak pengguna di jawaban ini */
    private array $refused = [];

    private ?BrowserTab $tab = null;

    /** Halaman seperti yang terakhir diterima model. */
    private ?PageView $seen = null;

    private function __construct(public readonly TurnFiles $files, private readonly BrowserProgram $program, private readonly bool $isAllowed) {}

    public static function for(PendingTurn $turn, TurnFiles $files): self
    {
        $program = app(BrowserProgram::class);
        $browser = new self($files, $program, Setting::browserAccess()->allows($files->isLocal) && $program->isInstalled());

        foreach ($turn->resumes === null ? [] : BrowserAction::query()->where('message_id', $turn->resumes->id)->orderBy('id')->get() as $action) {
            $browser->add($action);

            if ($action->status === CommandStatus::Declined) {
                $browser->refused[] = self::comparable($action);
            } elseif ($action->status !== CommandStatus::Cancelled) {
                $files->touchWeb();
            }
        }

        return $browser;
    }

    /** Saat melanjutkan jawaban, SDK membutuhkan alat yang tadi dijeda walaupun aksesnya sudah dimatikan. */
    public function isOffered(): bool
    {
        return $this->isAllowed || $this->actions !== [];
    }

    public function allows(string $url): bool
    {
        return $this->isAllowed && BrowserSite::allows($this->files->conversationId, SiteAddress::host($url), $this->files->isLocal);
    }

    /** Alasan pengguna harus memeriksa alamat atau teks yang akan sampai ke sebuah situs, atau kosong kalau tidak perlu. */
    public function reasonToCheckText(string $what): ?string
    {
        return match (true) {
            $this->files->isSecret() => "Percakapan ini memuat data khusus model lokal. Pastikan {$what} tidak membawa data itu.",
            $this->files->hasReadApp() => "Diminta setelah AI membaca isi aplikasi di PC ini. Pastikan {$what} tidak membawa data dari sana.",
            default => null,
        };
    }

    /**
     * @throws BrowserProblem|BrowserStopped
     */
    public function tab(): BrowserTab
    {
        return $this->tab ??= $this->program->tab($this->files->conversationId, $this->allows(...), $this->isStopped(...));
    }

    /** Pindah ke tab yang dibuka halaman tadi, atau tutup kalau situsnya belum diizinkan. */
    public function followOpened(): ?string
    {
        $opened = $this->tab()->opened();

        if ($opened === null) {
            return null;
        }

        if (! $this->allows($opened['url'])) {
            $this->tab()->closeTab($opened['id']);

            return $opened['url'];
        }

        $this->close();
        $this->tab = $this->program->follow($this->files->conversationId, $opened['id'], $this->allows(...), $this->isStopped(...));

        return null;
    }

    /**
     * Alamat halaman yang terbuka. Pengguna bisa berpindah sendiri, jadi izinnya diperiksa setiap kali.
     *
     * @throws BrowserProblem|BrowserStopped|InvalidBrowserAction
     */
    public function requirePage(): string
    {
        if ($this->tab === null && ! $this->program->hasTab($this->files->conversationId)) {
            throw new InvalidBrowserAction('Belum ada halaman yang terbuka. Panggil buka_situs dulu.');
        }

        $url = $this->tab()->url();
        $site = SiteAddress::host($url);

        return match (true) {
            $site === null => throw new InvalidBrowserAction('Belum ada halaman yang terbuka. Panggil buka_situs dulu.'),
            ! $this->allows($url) => throw new InvalidBrowserAction("Browser sekarang berada di {$site}, yang belum diizinkan, jadi isinya tidak bisa dibaca. Kalau memang dibutuhkan, panggil buka_situs dengan alamat situs itu."),
            default => $url,
        };
    }

    /**
     * @throws BrowserProblem|BrowserStopped|InvalidBrowserAction
     */
    public function read(): PageView
    {
        $view = $this->tab()->read();

        if (! $this->allows($view->url)) {
            throw new InvalidBrowserAction('Halamannya baru saja berpindah ke situs yang belum diizinkan, jadi isinya tidak dibaca.');
        }

        $this->files->touchWeb();

        return $this->seen = $view;
    }

    /**
     * Isi halaman untuk model.
     *
     * @param  bool  $onlyChanges  cukup bagian yang baru, kalau model sudah menerima halaman ini
     */
    public function describe(bool $onlyChanges): string
    {
        $this->requirePage();
        $size = (int) config('chat.browser.characters_per_part');
        $before = $onlyChanges ? $this->seen : null;
        $view = $this->read();

        return ($before === null ? null : $view->changesSince($before, $size)) ?? $view->part(1, $size);
    }

    public function has(string $toolCallId): bool
    {
        return isset($this->actions[$toolCallId]);
    }

    public function find(string $toolCallId): ?BrowserAction
    {
        return $this->actions[$toolCallId] ?? null;
    }

    /** Ambil tindakan yang akan dilaporkan. Sebagian server model memakai ulang nomor panggilannya, jadi hanya berlaku sekali. */
    public function take(string $toolCallId): ?BrowserAction
    {
        $action = $this->find($toolCallId);
        unset($this->actions[$toolCallId]);

        return $action;
    }

    public function add(BrowserAction $action): void
    {
        $this->actions[$action->tool_call_id] = $action;
    }

    public function wasRefused(BrowserAction $action): bool
    {
        return in_array(self::comparable($action), $this->refused, true);
    }

    /** Masih ada yang menunggu pengguna, jadi tindakan sesudahnya belum boleh dikerjakan. */
    public function isWaiting(): bool
    {
        return array_any($this->actions, fn (BrowserAction $action): bool => $action->status === CommandStatus::Pending);
    }

    public function close(): void
    {
        $this->tab?->close();
        $this->tab = null;
    }

    private function isStopped(): bool
    {
        return app(TurnRegistry::class)->active($this->files->conversationId) === null;
    }

    private static function comparable(BrowserAction $action): string
    {
        return $action->asks === BrowserAction::ASKS_SITE ? "situs {$action->site}" : implode(' ', [$action->kind->value, $action->url, $action->label, $action->text()]);
    }
}
