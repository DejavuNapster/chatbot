<?php

namespace App\Memory;

use App\Files\TurnFiles;
use App\Models\Memory;
use App\Models\MemoryChange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Semua perubahan ingatan yang berasal dari model lewat sini, supaya selalu tercatat dan bisa dibatalkan.
 */
class MemoryStore
{
    /** Jumlah huruf semua ingatan. */
    public function used(): int
    {
        return (int) Memory::query()->sum(DB::raw('length(text)'));
    }

    public function hasRoomFor(string $text, ?Memory $replacing = null): bool
    {
        return $this->used() - mb_strlen($replacing?->text ?? '') + mb_strlen($text) <= (int) config('chat.memory.max_total_length');
    }

    public function findSame(string $text, ?Memory $except = null): ?Memory
    {
        return Memory::query()->get()->except($except?->id)
            ->first(fn (Memory $memory): bool => $this->normalized($memory->text) === $this->normalized($text));
    }

    /**
     * @param  Collection<int, Memory>  $among
     * @return Collection<int, Memory>
     */
    public function similar(string $text, Collection $among): Collection
    {
        $words = Keywords::from($text);

        return $among->filter(fn (Memory $memory): bool => array_intersect(Keywords::from($memory->text), $words) !== [])->values();
    }

    /**
     * Fakta ini sudah pernah diusulkan, ditolak, atau dibatalkan pengguna di percakapan yang sama.
     */
    public function wasOffered(string $conversationId, string $text): bool
    {
        return MemoryChange::query()
            ->where('conversation_id', $conversationId)
            ->whereIn('status', [MemoryChangeStatus::Proposed, MemoryChangeStatus::Cancelled])
            ->pluck('text')
            ->contains(fn (?string $offered): bool => $offered !== null && $this->normalized($offered) === $this->normalized($text));
    }

    /**
     * Simpan fakta baru, atau ganti ingatan lama.
     *
     * @param  bool  $confirm  benar kalau pengguna harus menyetujuinya dulu
     */
    public function save(string $conversationId, string $text, ?Memory $replacing = null, bool $confirm = false): MemoryChange
    {
        $change = MemoryChange::query()->create([
            'conversation_id' => $conversationId,
            'memory_id' => $replacing?->id,
            'action' => $replacing === null ? MemoryAction::Save : MemoryAction::Replace,
            'status' => MemoryChangeStatus::Proposed,
            'text' => $text,
            'before' => $replacing?->text,
        ]);

        if (! $this->hasRoomFor($text, $replacing)) {
            $change->update(['status' => MemoryChangeStatus::Full]);
        } elseif (! $confirm) {
            $this->accept($change);
        }

        return $change;
    }

    /**
     * Usulan yang sama dan belum dijawab dipindahkan ke jawaban terbaru, bukan digandakan.
     */
    public function proposeForgetting(string $conversationId, Memory $memory): MemoryChange
    {
        return MemoryChange::query()->updateOrCreate([
            'conversation_id' => $conversationId,
            'memory_id' => $memory->id,
            'action' => MemoryAction::Forget,
            'status' => MemoryChangeStatus::Proposed,
        ], ['before' => $memory->text, 'message_id' => null]);
    }

    public function accept(MemoryChange $change): void
    {
        if ($change->status !== MemoryChangeStatus::Proposed) {
            return;
        }

        if ($change->action !== MemoryAction::Forget && ! $this->hasRoomFor($change->text, $change->memory)) {
            $change->update(['status' => MemoryChangeStatus::Full]);

            return;
        }

        DB::transaction(function () use ($change): void {
            $memory = $change->memory;

            if ($change->action === MemoryAction::Forget) {
                $change->update(['status' => MemoryChangeStatus::Applied, 'memory_id' => null]);
                $memory?->delete();

                return;
            }

            $before = $memory?->text;
            $memory ??= new Memory(['conversation_id' => $change->conversation_id]);
            $memory->fill([
                'text' => $change->text,
                // Fakta dari folder khusus lokal tidak boleh keluar lewat ingatan.
                'local_only' => $memory->local_only || TurnFiles::hasSecretsIn($change->conversation_id),
            ])->save();

            $change->update(['status' => MemoryChangeStatus::Applied, 'memory_id' => $memory->id, 'before' => $before]);
            $change->setRelation('memory', $memory);
        });
    }

    /**
     * Tolak usulan, atau batalkan perubahan yang sudah tersimpan.
     *
     * @return bool salah kalau ingatannya sudah berubah lagi, sehingga tidak ada yang dibatalkan
     */
    public function cancel(MemoryChange $change): bool
    {
        if ($change->status !== MemoryChangeStatus::Proposed && ! $change->canUndo()) {
            return false;
        }

        DB::transaction(function () use ($change): void {
            if ($change->canUndo()) {
                $change->before === null
                    ? $change->memory->delete()
                    : $change->memory->update(['text' => $change->before]);
            }

            $change->update(['status' => MemoryChangeStatus::Cancelled]);
        });

        return true;
    }

    /** Ada perubahan yang belum punya jawaban untuk menampilkannya. */
    public function hasUnattached(string $conversationId): bool
    {
        return $this->unattached($conversationId)->exists();
    }

    /** Tampilkan perubahan dari giliran ini di bawah jawabannya. */
    public function attach(string $conversationId, string $messageId): void
    {
        $this->unattached($conversationId)->update(['message_id' => $messageId]);
    }

    /** Jawaban yang gagal akan diganti, jadi keterangannya menunggu jawaban berikutnya. */
    public function detach(string $messageId): void
    {
        MemoryChange::query()->where('message_id', $messageId)->update(['message_id' => null]);
    }

    /** Jawabannya dihapus: keterangannya ikut hilang, ingatannya tetap ada. */
    public function deleteChanges(string $messageId): void
    {
        MemoryChange::query()->where('message_id', $messageId)->delete();
    }

    /** Percakapannya dihapus: keterangannya ikut hilang, ingatannya tetap ada tanpa tautan asal. */
    public function releaseConversation(string $conversationId): void
    {
        MemoryChange::query()->where('conversation_id', $conversationId)->delete();
        Memory::query()->where('conversation_id', $conversationId)->update(['conversation_id' => null]);
    }

    /**
     * @return Builder<MemoryChange>
     */
    private function unattached(string $conversationId): Builder
    {
        return MemoryChange::query()->where('conversation_id', $conversationId)->whereNull('message_id');
    }

    private function normalized(string $text): string
    {
        return rtrim(mb_strtolower(Str::squish($text)), '.,;! ');
    }
}
