<?php

namespace App\Chat;

use App\Memory\MemoryStore;
use App\Models\ConversationSummary;
use App\Models\Upload;
use App\Skills\SkillStore;
use App\Uploads\UploadStore;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Models\ConversationMessage;

/**
 * Menghapus sebagian pesan di sebuah percakapan. Ingatan, skill, dan catatan tindakan di PC tetap ada.
 */
class MessageRemover
{
    public function __construct(
        private readonly MemoryStore $memories,
        private readonly SkillStore $skills,
        private readonly UploadStore $uploads,
        private readonly Proposals $proposals,
    ) {}

    /** Hapus pesan ini dan jawabannya. */
    public function removeTurn(ConversationMessage $question): void
    {
        $messages = $this->startingAt($question);
        $next = $messages->skip(1)->search(fn (ConversationMessage $message): bool => $message->role === 'user');

        $this->remove($next === false ? $messages : $messages->take($next));
    }

    /**
     * Hapus pesan ini dan semua pesan sesudahnya, karena pesannya akan diganti.
     *
     * @param  Collection<int, Upload>  $kept  lampiran yang dibawa ke pesan penggantinya
     */
    public function removeFrom(ConversationMessage $question, Collection $kept): void
    {
        $this->remove($this->startingAt($question), $kept);
    }

    /**
     * @return Collection<int, ConversationMessage>
     */
    private function startingAt(ConversationMessage $question): Collection
    {
        return ConversationMessage::query()
            ->where('conversation_id', $question->conversation_id)
            ->where('id', '>=', $question->id)
            ->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, ConversationMessage>  $messages
     * @param  ?Collection<int, Upload>  $kept
     */
    private function remove(Collection $messages, ?Collection $kept = null): void
    {
        DB::transaction(function () use ($messages, $kept): void {
            // Ringkasan yang memuat pesan ini akan tetap mengirim isinya ke model.
            ConversationSummary::query()
                ->where('conversation_id', $messages->first()->conversation_id)
                ->where('through_message_id', '>=', $messages->first()->id)
                ->delete();

            foreach ($messages->where('role', 'assistant') as $answer) {
                $this->memories->deleteChanges($answer->id);
                $this->skills->deleteDrafts($answer->id);
                $this->proposals->discard($answer->id);
            }

            ConversationMessage::query()->whereKey($messages->modelKeys())->delete();

            // Terakhir, karena filenya tidak bisa kembali kalau langkah lain gagal.
            $this->uploads->deleteMany($messages
                ->flatMap(fn (ConversationMessage $message): array => Upload::attachedTo($message)->modelKeys())
                ->diff($kept?->modelKeys())->values()->all());
        });
    }
}
