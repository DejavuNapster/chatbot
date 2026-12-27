<?php

namespace App\Skills;

use App\Chat\TurnContext;
use App\Files\TurnFiles;
use App\Models\Skill;
use App\Models\SkillDraft;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Models\ConversationMessage;

class SkillStore
{
    /** Skill dengan nama ini, tanpa membedakan huruf besar dan spasi ganda. */
    public function named(string $name): ?Skill
    {
        return Skill::query()->get()->first(fn (Skill $skill): bool => self::comparable($skill->name) === self::comparable($name));
    }

    public function isFull(): bool
    {
        return Skill::query()->count() >= (int) config('chat.skills.max_count');
    }

    /**
     * Simpan isi dari pengguna. Berkas pendukungnya hanya diganti kalau ikut dikirim.
     *
     * @param  array<string, mixed>  $details
     */
    public function write(Skill $skill, array $details): void
    {
        DB::transaction(function () use ($skill, $details): void {
            $skill->fill(Arr::except($details, 'files'))->save();

            if (isset($details['files'])) {
                $skill->files()->delete();
                $skill->files()->createMany(array_map(fn (array $file): array => ['path' => $file['path'], 'content' => (string) $file['content']], $details['files']));
            }
        });
    }

    /**
     * Simpan draf dari model. Draf bernama sama yang belum diputuskan di percakapan ini diganti.
     *
     * @param  array{name: string, when_to_use: string, steps: string}  $details
     */
    public function propose(TurnContext $turn, array $details, ?Skill $changing): SkillDraft
    {
        $conversationId = $turn->files->conversationId;
        $isLocalOnly = $turn->files->isSecret() || $changing?->local_only || TurnFiles::hasSecretsIn($conversationId);

        // Drafnya ikut di riwayat, jadi harus sudah ditahan sebelum pengguna memutuskan.
        if ($isLocalOnly) {
            $turn->files->markSecret();
        }

        $draft = SkillDraft::query()->where('conversation_id', $conversationId)->where('status', DraftStatus::Proposed)->get()
            ->first(fn (SkillDraft $draft): bool => self::comparable($draft->name) === self::comparable($details['name'])) ?? new SkillDraft;

        $draft->fill([
            ...$details,
            'name' => $changing->name ?? $details['name'],
            'conversation_id' => $conversationId,
            'message_id' => null,
            'skill_id' => $changing?->id,
            'local_only' => $isLocalOnly,
            'before' => $changing?->content(),
            'read' => $turn->materials(),
            'status' => DraftStatus::Proposed,
        ])->save();

        return $draft;
    }

    /**
     * @param  array{name: string, when_to_use: string, steps: string, local_only?: bool}  $details  isi yang disetujui pengguna, mungkin sudah diubahnya
     * @return bool salah kalau skill-nya sudah berubah sejak draf ini disusun
     */
    public function save(SkillDraft $draft, array $details): bool
    {
        return DB::transaction(function () use ($draft, $details): bool {
            $draft->refresh();

            if ($draft->status !== DraftStatus::Proposed) {
                return true;
            }

            if ($draft->isStale()) {
                return false;
            }

            $skill = $draft->skill ?? new Skill(['conversation_id' => $draft->conversation_id]);
            $skill->fill($details)->save();
            $draft->fill([...$details, 'skill_id' => $skill->id, 'status' => DraftStatus::Saved])->save();

            if ($skill->local_only) {
                ConversationMessage::query()->whereKey($draft->message_id)->update(['meta->secret' => true]);
            }

            return true;
        });
    }

    public function discard(SkillDraft $draft): void
    {
        SkillDraft::query()->whereKey($draft->id)->where('status', DraftStatus::Proposed)->update(['status' => DraftStatus::Discarded]);
    }

    /** Tampilkan draf dari giliran ini di bawah jawabannya. */
    public function attach(string $conversationId, string $messageId): void
    {
        SkillDraft::query()->where('conversation_id', $conversationId)->whereNull('message_id')->update(['message_id' => $messageId]);
    }

    /** Giliran gagal dikirim ulang: drafnya pindah ke jawaban berikutnya. */
    public function detach(string $messageId): void
    {
        SkillDraft::query()->where('message_id', $messageId)->update(['message_id' => null]);
    }

    /** Jawabannya dihapus: drafnya ikut hilang, skill yang sudah disimpan tetap ada. */
    public function deleteDrafts(string $messageId): void
    {
        SkillDraft::query()->where('message_id', $messageId)->delete();
    }

    public function hasUnattached(string $conversationId): bool
    {
        return SkillDraft::query()->where('conversation_id', $conversationId)->whereNull('message_id')->exists();
    }

    /** Percakapannya dihapus: skill-nya tetap ada tanpa tautan asal, dan drafnya ikut terhapus. */
    public function releaseConversation(string $conversationId): void
    {
        Skill::query()->where('conversation_id', $conversationId)->update(['conversation_id' => null]);
        SkillDraft::query()->where('conversation_id', $conversationId)->delete();
    }

    public static function comparable(string $name): string
    {
        return mb_strtolower(Str::squish($name));
    }
}
