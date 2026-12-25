<?php

namespace App\Skills;

use App\Chat\PendingTurn;
use App\Files\TurnFiles;
use App\Models\Skill;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Laravel\Ai\Models\ConversationMessage;

/**
 * Keadaan skill selama satu giliran: apa yang boleh diketahui model ini, dan apa yang dipakainya.
 */
class TurnSkills
{
    /** "Jurus" adalah sebutan lama untuk skill, dan tetap dikenali. */
    private const MENTIONS = ['skill', 'jurus'];

    /** @var array<int, string> nama skill yang dipakai di jawaban ini, menurut nomornya */
    private array $used = [];

    /** @var Collection<int, Skill> */
    private Collection $called;

    /** @var list<int> skill yang isinya sudah dibaca model di giliran ini */
    private array $read = [];

    private int $drafts = 0;

    /**
     * @param  Collection<int, Skill>  $visible
     * @param  bool  $isMentioned  pengguna menyebut skill di pesan ini
     * @param  bool  $canDraft  pengguna pernah menulisnya di percakapan ini, jadi draf bukan permintaan dari isi file
     */
    private function __construct(
        private readonly TurnFiles $files,
        private readonly Collection $visible,
        public readonly bool $isMentioned,
        public readonly bool $canDraft,
    ) {
        $this->called = new Collection;
    }

    public static function for(PendingTurn $turn, TurnFiles $files): self
    {
        $isMentioned = Str::contains($turn->text, self::MENTIONS, ignoreCase: true);
        $canDraft = $isMentioned || ConversationMessage::query()
            ->where('conversation_id', $turn->conversationId)
            ->where('role', 'user')
            ->where(fn (Builder $query) => array_map(fn (string $word) => $query->orWhereLike('content', "%{$word}%"), self::MENTIONS))
            ->exists();
        $skills = new self($files, Skill::visibleTo($files->isLocal)->orderBy('id')->get(), $isMentioned, $canDraft);

        // Saat jawaban dilanjutkan, pesannya kosong dan skill-nya sudah tercatat di jawaban itu.
        $skills->used = array_column($turn->resumes?->meta['skills'] ?? [], 'name', 'id');

        if (($called = $skills->visible->find(SkillCall::in($turn->text))) !== null) {
            $skills->use($called);
        }

        $skills->called = $skills->visible->only(array_keys($skills->used));

        return $skills;
    }

    /**
     * @return Collection<int, Skill>
     */
    public function visible(): Collection
    {
        return $this->visible;
    }

    /**
     * Skill yang langkahnya harus sudah ada di petunjuk sejak awal giliran ini.
     *
     * @return Collection<int, Skill>
     */
    public function called(): Collection
    {
        return $this->called;
    }

    public function find(string $name): ?Skill
    {
        return $this->visible->first(fn (Skill $skill): bool => SkillStore::comparable($skill->name) === SkillStore::comparable(ltrim($name, '/ ')));
    }

    public function use(Skill $skill): void
    {
        $this->used[$skill->id] = $skill->name;
        $this->markRead($skill);
    }

    public function markRead(Skill $skill): void
    {
        $this->read[] = $skill->id;

        if ($skill->local_only) {
            $this->files->markSecret();
        }
    }

    public function hasRead(Skill $skill): bool
    {
        return in_array($skill->id, $this->read, true);
    }

    /**
     * @return bool salah kalau batas draf dalam satu jawaban sudah tercapai
     */
    public function countDraft(): bool
    {
        return ++$this->drafts <= (int) config('chat.skills.max_drafts_per_turn');
    }

    /**
     * @return array{skills: list<array{id: int, name: string}>}
     */
    public function meta(): array
    {
        return ['skills' => array_map(fn (int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($this->used), $this->used)];
    }
}
