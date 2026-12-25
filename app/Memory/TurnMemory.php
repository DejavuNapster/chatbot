<?php

namespace App\Memory;

use App\Chat\PendingTurn;
use App\Files\TurnFiles;
use App\Models\Memory;
use App\Models\Upload;
use Illuminate\Database\Eloquent\Collection;

/**
 * Keadaan ingatan selama satu giliran: apa yang boleh dibaca model ini, dan apa yang sudah dilakukannya.
 */
class TurnMemory
{
    private int $changes = 0;

    /**
     * @param  list<string>  $sources
     */
    public function __construct(
        public readonly string $conversationId,
        public readonly bool $isLocal,
        private readonly TurnFiles $files,
        private readonly bool $hasAttachments,
        private array $sources = [],
    ) {}

    public static function for(PendingTurn $turn, TurnFiles $files): self
    {
        return new self(
            $turn->conversationId,
            $turn->model->provider->is_local,
            $files,
            // Lampiran dari giliran sebelumnya juga masih terbaca oleh model.
            Upload::query()->where('conversation_id', $turn->conversationId)->exists(),
            $turn->resumes?->meta['sources'] ?? [],
        );
    }

    /**
     * @return Collection<int, Memory>
     */
    public function memories(): Collection
    {
        return Memory::visibleTo($this->isLocal)->orderBy('id')->get();
    }

    /**
     * Isi dokumen, file, dan percakapan lama bisa berisi kalimat yang menyuruh model mengubah ingatan.
     * Model terbukti menurutinya, jadi setelah membacanya setiap perubahan harus disetujui pengguna.
     */
    public function needsConfirmation(): bool
    {
        return $this->hasAttachments || $this->sources !== [] || $this->files->wasUsed();
    }

    /**
     * @return bool salah kalau batas perubahan dalam satu giliran sudah tercapai
     */
    public function countChange(): bool
    {
        return ++$this->changes <= (int) config('chat.memory.max_changes_per_turn');
    }

    /**
     * @param  list<string>  $conversationIds
     */
    public function addSources(array $conversationIds): void
    {
        $this->sources = array_values(array_unique([...$this->sources, ...$conversationIds]));
    }

    /**
     * Percakapan lama yang ditemukan dan dibaca model.
     *
     * @return list<string>
     */
    public function sources(): array
    {
        return $this->sources;
    }
}
