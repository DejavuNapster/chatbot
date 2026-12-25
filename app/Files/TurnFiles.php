<?php

namespace App\Files;

use App\Chat\PendingTurn;
use App\Models\Folder;
use App\Models\Setting;
use App\Pc\PcAccess;
use Illuminate\Support\Collection;
use Laravel\Ai\Models\ConversationMessage;

/**
 * Keadaan file selama satu giliran: apa yang boleh dipakai model ini, dan apa yang sudah dibacanya.
 */
class TurnFiles
{
    private bool $isUsed = false;

    private bool $isSecret = false;

    /** @var list<string> */
    private array $read = [];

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

        return new self(
            $turn->conversationId,
            $isLocal,
            FolderAccess::forModel($isLocal),
            Setting::pcAccess(),
            self::wasUsedIn($turn->conversationId),
        );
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

    private static function wasUsedIn(string $conversationId): bool
    {
        return ConversationMessage::query()->where('conversation_id', $conversationId)->where('meta->used_files', true)->exists();
    }
}
