<?php

namespace App\Desktop;

use App\Chat\PendingTurn;
use App\Chat\TurnRegistry;
use App\Files\TurnFiles;
use App\Models\DesktopAction;
use App\Models\DesktopApp;
use App\Models\Setting;
use App\Pc\CommandStatus;

/**
 * Keadaan aplikasi selama satu giliran: apakah boleh dipakai model ini, dan apa saja yang sudah dikerjakannya.
 */
class TurnDesktop
{
    private const MAX_MISSED_APPS = 2;

    /** @var array<string, DesktopAction> tindakan di jawaban ini, menurut panggilannya */
    private array $actions = [];

    /** @var list<string> tindakan yang ditolak pengguna di jawaban ini */
    private array $refused = [];

    /** Jendela yang terakhir dibaca, atau kosong kalau mungkin sudah berubah. */
    private ?WindowView $view = null;

    /** Jendela seperti yang terakhir diterima model. */
    private ?WindowView $seen = null;

    /** Banyaknya nama aplikasi yang tidak ditemukan di jawaban ini. */
    private int $missedApps = 0;

    /** Jendela yang gambarnya sudah diberikan ke program resmi. */
    private ?WindowView $handedOver = null;

    /** Jendela yang gambarnya diminta model. Tindakan berikutnya di sana ikut melaporkan gambarnya. */
    private ?int $watched = null;

    private function __construct(
        public readonly TurnFiles $files,
        private readonly Desktop $desktop,
        private readonly ElementNumbers $numbers,
        private readonly PictureEditor $editor,
        private readonly bool $isAllowed,
        private readonly bool $canSee,
    ) {}

    public static function for(PendingTurn $turn, TurnFiles $files): self
    {
        $service = app(Desktop::class);
        $desktop = new self(
            $files,
            $service,
            app(ElementNumbers::class),
            app(PictureEditor::class),
            Setting::desktopAccess()->allows($files->isLocal) && $service->isAvailable(),
            $turn->model->supports_images && PictureEditor::isAvailable(),
        );

        foreach ($turn->resumes === null ? [] : DesktopAction::query()->where('message_id', $turn->resumes->id)->orderBy('id')->get() as $action) {
            $desktop->add($action);

            if ($action->status === CommandStatus::Declined) {
                $desktop->refused[] = self::comparable($action);
            } elseif ($action->status !== CommandStatus::Cancelled) {
                $files->touchApp($action->app);
            }
        }

        return $desktop;
    }

    /** Saat melanjutkan jawaban, SDK membutuhkan alat yang tadi dijeda walaupun aksesnya sudah dimatikan. */
    public function isOffered(): bool
    {
        return $this->isAllowed || $this->actions !== [];
    }

    public function allows(string $app): bool
    {
        return $this->isAllowed && DesktopApp::allows($this->files->conversationId, $app, $this->files->isLocal);
    }

    /**
     * Jendela yang sedang dipakai percakapan ini. Izinnya diperiksa setiap kali, karena pengguna bisa mencabutnya.
     *
     * @throws InvalidDesktopAction|DesktopProblem
     */
    public function current(): AppWindow
    {
        $last = DesktopAction::query()->where('conversation_id', $this->files->conversationId)->where('status', CommandStatus::Finished)->whereNotNull('handle')->latest('id')->first();

        return match (true) {
            $last === null => throw new InvalidDesktopAction('Belum ada aplikasi yang dibuka. Panggil buka_aplikasi dulu.'),
            ! $this->allows($last->app) => throw new InvalidDesktopAction("{$last->app_name} belum diizinkan untuk model ini. Kalau memang dibutuhkan, panggil buka_aplikasi lagi."),
            $last->handle === 0 => throw DesktopProblem::reported('closed'),
            default => $last->appWindow(),
        };
    }

    /**
     * @param  bool  $withPicture  tangkap jendelanya juga, walaupun isinya sudah bisa dibaca sebagai teks
     *
     * @throws InvalidDesktopAction|DesktopProblem|DesktopStopped
     */
    public function read(bool $withPicture = false): WindowView
    {
        $this->ensureRunning();
        $window = $this->current();
        $this->watched = $withPicture ? $window->handle : $this->watched;

        return $this->seen = $this->accept($this->desktop->read($window, $this->pictureUse($window->handle)));
    }

    public function missApp(): void
    {
        $this->missedApps++;
    }

    /**
     * Model lokal suka mencoba nama lain sampai ada yang cocok, lalu memakai aplikasi yang tidak diminta pengguna.
     *
     * @throws InvalidDesktopAction
     */
    public function ensureNotGuessing(): void
    {
        if ($this->missedApps >= self::MAX_MISSED_APPS) {
            throw new InvalidDesktopAction('Tidak dikerjakan. Sudah dua kali tidak ditemukan, dan membuka aplikasi lain tidak membantu. Akhiri jawabanmu sekarang dan tanyakan nama aplikasinya ke pengguna.');
        }
    }

    /** Kosong kalau pengguna mematikan tangkapan layar. */
    public function pictureUse(?int $handle): ?PictureUse
    {
        return match (true) {
            ! Setting::usesPictures() => null,
            $handle !== null && $handle === $this->watched => PictureUse::Always,
            default => PictureUse::WhenNeeded,
        };
    }

    /**
     * Gambar jendela yang terakhir dibaca model, dengan nomor yang sama seperti di teksnya.
     *
     * @return ?array{mime: string, data: string}
     */
    public function picture(): ?array
    {
        return $this->canSee && $this->seen?->picture?->isBlank === false ? $this->editor->numbered($this->seen) : null;
    }

    /**
     * Seperti picture(), tetapi hanya sekali untuk setiap jendela. Program resmi menyimpan sendiri yang sudah diterimanya.
     *
     * @return ?array{mime: string, data: string}
     */
    public function newPicture(): ?array
    {
        if ($this->seen === $this->handedOver) {
            return null;
        }

        $this->handedOver = $this->seen;

        return $this->picture();
    }

    /** Potongan untuk kartunya. */
    public function cutAround(WindowElement $element): ?string
    {
        return $this->view?->picture === null ? null : $this->editor->around($this->view->picture, $element);
    }

    /** Jendela seperti yang ditinggalkan tindakan terakhir. Kosong kalau tidak diketahui, jadi dibaca lagi saat dibutuhkan. */
    public function show(?WindowState $state): void
    {
        $this->view = null;

        if ($state !== null) {
            $this->accept($state);
        }
    }

    /**
     * Isi jendela untuk model.
     *
     * @param  bool  $onlyChanges  cukup bagian yang baru, kalau model sudah menerima jendela ini
     *
     * @throws InvalidDesktopAction|DesktopProblem|DesktopStopped
     */
    public function describe(bool $onlyChanges): string
    {
        $size = (int) config('chat.desktop.characters_per_part');
        $before = $onlyChanges ? $this->seen : null;
        $view = $this->view ?? $this->read();
        $this->seen = $view;

        return ($before === null ? null : $view->changesSince($before, $size)) ?? $view->part(1, $size);
    }

    /**
     * @throws InvalidDesktopAction|DesktopProblem|DesktopStopped
     */
    public function view(): WindowView
    {
        return $this->view ?? $this->read();
    }

    /**
     * @throws DesktopStopped
     */
    public function ensureRunning(): void
    {
        if (app(TurnRegistry::class)->active($this->files->conversationId) === null) {
            throw new DesktopStopped;
        }
    }

    public function has(string $toolCallId): bool
    {
        return isset($this->actions[$toolCallId]);
    }

    public function find(string $toolCallId): ?DesktopAction
    {
        return $this->actions[$toolCallId] ?? null;
    }

    /** Ambil tindakan yang akan dilaporkan. Sebagian server model memakai ulang nomor panggilannya, jadi hanya berlaku sekali. */
    public function take(string $toolCallId): ?DesktopAction
    {
        $action = $this->find($toolCallId);
        unset($this->actions[$toolCallId]);

        return $action;
    }

    public function add(DesktopAction $action): void
    {
        $this->actions[$action->tool_call_id] = $action;
    }

    public function wasRefused(DesktopAction $action): bool
    {
        return in_array(self::comparable($action), $this->refused, true);
    }

    /** Masih ada yang menunggu pengguna, jadi tindakan sesudahnya belum boleh dikerjakan. */
    public function isWaiting(): bool
    {
        return array_any($this->actions, fn (DesktopAction $action): bool => $action->status === CommandStatus::Pending);
    }

    private function accept(WindowState $state): WindowView
    {
        $this->files->touchApp($state->window->key);

        return $this->view = $this->numbers->apply($this->files->conversationId, $state, $this->canSee);
    }

    private static function comparable(DesktopAction $action): string
    {
        return $action->asks === DesktopAction::ASKS_APP ? "aplikasi {$action->app}" : implode(' ', [$action->kind->value, $action->app, $action->label, $action->text()]);
    }
}
