<?php

namespace App\Skills;

use App\Chat\PendingTurn;
use App\Files\TurnFiles;
use App\Models\Skill;
use Illuminate\Database\Eloquent\Collection;

/**
 * Keadaan jurus selama satu giliran: apa yang boleh diketahui model ini, dan apa yang dipakainya.
 */
class TurnSkills
{
    /** @var array<int, string> nama jurus yang dipakai di jawaban ini, menurut nomornya */
    private array $used = [];

    /** @var Collection<int, Skill> */
    private Collection $called;

    /**
     * @param  Collection<int, Skill>  $visible
     */
    private function __construct(private readonly TurnFiles $files, private readonly Collection $visible)
    {
        $this->called = new Collection;
    }

    public static function for(PendingTurn $turn, TurnFiles $files): self
    {
        $skills = new self($files, Skill::visibleTo($files->isLocal)->orderBy('id')->get());

        // Saat jawaban dilanjutkan, pesannya kosong dan jurusnya sudah tercatat di jawaban itu.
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
     * Jurus yang langkahnya harus sudah ada di petunjuk sejak awal giliran ini.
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

        if ($skill->local_only) {
            $this->files->markSecret();
        }
    }

    /**
     * @return array{skills: list<array{id: int, name: string}>}
     */
    public function meta(): array
    {
        return ['skills' => array_map(fn (int $id, string $name): array => ['id' => $id, 'name' => $name], array_keys($this->used), $this->used)];
    }
}
