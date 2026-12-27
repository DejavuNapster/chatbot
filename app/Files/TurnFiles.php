<?php

namespace App\Files;

use App\Chat\PendingTurn;
use App\Models\FilePlan;
use App\Models\FilePlanItem;
use App\Models\Folder;
use App\Models\Setting;
use App\Pc\PcAccess;
use Illuminate\Support\Collection;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;

/**
 * Keadaan file selama satu giliran: apa yang boleh dipakai model ini, dan apa yang sudah dibacanya.
 */
class TurnFiles
{
    private const WEB = 'web';

    private bool $isUsed = false;

    private bool $isSecret = false;

    /** @var list<string> halaman web dan aplikasi yang isinya sudah dibaca di jawaban ini */
    private array $outside = [];

    /** @var list<string> */
    private array $read = [];

    /** @var array<string, FilePlan> rencana di jawaban ini, menurut panggilan alatnya */
    private array $plans = [];

    /** @var list<string> jalur yang ditolak pengguna di jawaban ini */
    private array $refused = [];

    public function __construct(
        public readonly string $conversationId,
        public readonly bool $isLocal,
        public readonly FolderAccess $access,
        private readonly PcAccess $pcAccess,
        private readonly bool $wasUsedBefore = false,
    ) {}

    public static function for(PendingTurn $turn): self
    {
        $isLocal = $turn->model->provider->is_local;

        $files = new self(
            $turn->conversationId,
            $isLocal,
            FolderAccess::forModel($isLocal),
            Setting::pcAccess(),
            self::wasUsedIn($turn->conversationId),
        );

        if ($turn->resumes !== null) {
            $files->continueFrom($turn->resumes);
        }

        // Model lokal masih membaca jawaban rahasia sebelumnya, jadi jawabannya bisa mengulang isinya.
        $files->isSecret = $files->isSecret || ($isLocal && self::hasSecretsIn($turn->conversationId));

        return $files;
    }

    /** Ada jawaban di percakapan ini yang memakai data khusus model lokal. */
    public static function hasSecretsIn(string $conversationId): bool
    {
        return ConversationMessage::query()->where('conversation_id', $conversationId)->where('meta->secret', true)->exists();
    }

    /**
     * @return Collection<int, Folder>
     */
    public function folders(): Collection
    {
        return $this->access->folders();
    }

    /** Saat melanjutkan jawaban, SDK membutuhkan alat yang tadi dijeda walaupun foldernya sudah dicabut. */
    public function canChange(): bool
    {
        return $this->plans !== [] || $this->folders()->contains(fn (Folder $folder): bool => $folder->can_write);
    }

    /**
     * Mode izin percakapan ini. Dibaca setiap kali, karena pengguna bisa menggantinya selagi model menjawab.
     */
    public function isAutomatic(): bool
    {
        return (bool) Conversation::query()->whereKey($this->conversationId)->value('is_automatic');
    }

    /**
     * Benar kalau rencana ini boleh langsung dijalankan. Penghapusan dan rencana besar selalu menunggu pengguna.
     *
     * @param  list<array<string, mixed>>  $items  isi kolom untuk setiap item
     */
    public function mayRunNow(array $items): bool
    {
        return count($items) <= config('chat.files.max_automatic_items')
            && ! in_array(FileAction::Delete, array_column($items, 'action'), true)
            && ! $this->hasReadOutside()
            && $this->isAutomatic();
    }

    public function plan(string $toolCallId): ?FilePlan
    {
        return $this->plans[$toolCallId] ?? null;
    }

    /** Ambil rencana yang akan dilaporkan. Sebagian server model memakai ulang nomor panggilannya, jadi rencananya hanya berlaku sekali. */
    public function takePlan(string $toolCallId): ?FilePlan
    {
        $plan = $this->plan($toolCallId);
        unset($this->plans[$toolCallId]);

        return $plan;
    }

    public function addPlan(FilePlan $plan): void
    {
        $this->plans[$plan->tool_call_id] = $plan;
    }

    /**
     * Yang baru saja ditolak pengguna di jawaban ini. Model lokal sering langsung mengajukannya lagi.
     *
     * @param  list<array<string, mixed>>  $items  isi kolom untuk setiap item
     * @return list<string>
     */
    public function refusedAmong(array $items): array
    {
        return array_values(array_intersect(array_map(fn (array $item): string => $item['source'] ?? $item['target'], $items), $this->refused));
    }

    public function canSeePc(): bool
    {
        return $this->pcAccess->allows($this->isLocal);
    }

    /**
     * Buka jalur yang diminta model, dan catat bahwa gilirannya sudah menyentuh file.
     *
     * @throws PathNotAllowed
     */
    public function open(string $path): FilePath
    {
        $found = $this->access->resolve($path);

        // Folder terdaftar lain di dalamnya ikut terlihat saat isi folder ini dilihat atau dicari.
        $this->touch($this->folders()->filter(fn (Folder $folder): bool => $folder->is($found->folder) || WindowsPath::isInside($folder->path, $found->real)));

        return $found;
    }

    /**
     * Pencarian di semua folder dan daftar folder menyentuh semuanya sekaligus.
     *
     * @param  Collection<int, Folder>|null  $folders
     */
    public function touch(?Collection $folders = null): void
    {
        $this->isUsed = true;
        $this->isSecret = $this->isSecret || ($folders ?? $this->folders())->contains(fn (Folder $folder): bool => $folder->local_only);
    }

    public function touchPc(): void
    {
        $this->isUsed = true;
        $this->isSecret = $this->isSecret || ! $this->pcAccess->allows(isLocal: false);
    }

    /** Hasil perintah bisa memuat apa saja di PC ini, jadi diperlakukan seperti folder rahasia. */
    public function touchCommand(): void
    {
        $this->isUsed = true;
        $this->isSecret = $this->isSecret || $this->isLocal;
    }

    /** Hasil alat dari server bisa memuat apa saja, termasuk kalimat yang menyuruh model. */
    public function touchTool(bool $isLocalOnly): void
    {
        $this->isUsed = true;
        $this->isSecret = $this->isSecret || $isLocalOnly;
    }

    /** Jawabannya memakai data lain yang hanya boleh dibaca model lokal. */
    public function markSecret(): void
    {
        $this->isSecret = true;
    }

    /** Isi file ini, sebagian atau seluruhnya, sudah terkirim ke model. */
    public function markRead(string $path): void
    {
        $this->read = array_values(array_unique([...$this->read, $path]));
    }

    /**
     * Nama dan isi file bisa memuat kalimat jebakan, dan jawaban lama masih terbaca di giliran berikutnya.
     */
    public function wasUsed(): bool
    {
        return $this->isUsed || $this->wasUsedBefore;
    }

    public function touchWeb(): void
    {
        $this->outside[] = self::WEB;
        $this->touchTool(false);
    }

    public function touchApp(string $app): void
    {
        $this->outside[] = $app;
        $this->touchTool(false);
    }

    /**
     * Halaman web dan isi aplikasi bisa menyuruh model, jadi sesudah membacanya tidak ada lagi yang langsung dijalankan di luar sana.
     */
    public function hasReadOutside(?string $exceptApp = null): bool
    {
        return array_diff($this->outside, [$exceptApp]) !== [];
    }

    /** Isi aplikasi bisa pribadi, jadi tidak boleh ikut ke alamat atau formulir web tanpa ditanya. */
    public function hasReadApp(): bool
    {
        return array_diff($this->outside, [self::WEB]) !== [];
    }

    /** Giliran ini sudah memakai data yang hanya boleh dibaca model lokal. */
    public function isSecret(): bool
    {
        return $this->isSecret;
    }

    /**
     * @return array{files: list<string>, used_files: bool, secret: bool}
     */
    public function meta(): array
    {
        return ['files' => $this->read, 'used_files' => $this->isUsed, 'secret' => $this->isSecret];
    }

    private function continueFrom(ConversationMessage $answer): void
    {
        $this->read = $answer->meta['files'] ?? [];
        $this->isUsed = $answer->meta['used_files'] ?? false;
        $this->isSecret = $answer->meta['secret'] ?? false;

        $plans = FilePlan::query()->where('message_id', $answer->id)->with('items')->orderBy('id')->get()->each($this->addPlan(...));

        // Folder baru tidak dihitung, karena bisa dibutuhkan lagi oleh file lain.
        $this->refused = $plans
            ->flatMap(fn (FilePlan $plan): Collection => $plan->status === PlanStatus::Declined ? $plan->items : $plan->items->where('note', FilePlanItem::NOT_CHOSEN))
            ->reject(fn (FilePlanItem $item): bool => $item->action === FileAction::MakeFolder)
            ->map(fn (FilePlanItem $item): string => $item->source ?? $item->target)
            ->values()->all();
    }

    private static function wasUsedIn(string $conversationId): bool
    {
        return ConversationMessage::query()->where('conversation_id', $conversationId)->where('meta->used_files', true)->exists();
    }
}
