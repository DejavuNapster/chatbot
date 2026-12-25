<?php

namespace App\Skills;

use App\Models\Skill;
use Illuminate\Support\Str;

class SkillStore
{
    /** Jurus dengan nama ini, tanpa membedakan huruf besar dan spasi ganda. */
    public function named(string $name): ?Skill
    {
        return Skill::query()->get()->first(fn (Skill $skill): bool => self::comparable($skill->name) === self::comparable($name));
    }

    public function isFull(): bool
    {
        return Skill::query()->count() >= (int) config('chat.skills.max_count');
    }

    /** Percakapannya dihapus: jurusnya tetap ada tanpa tautan asal. */
    public function releaseConversation(string $conversationId): void
    {
        Skill::query()->where('conversation_id', $conversationId)->update(['conversation_id' => null]);
    }

    public static function comparable(string $name): string
    {
        return mb_strtolower(Str::squish($name));
    }
}
