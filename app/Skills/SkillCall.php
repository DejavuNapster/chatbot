<?php

namespace App\Skills;

use App\Models\ProviderModel;
use App\Models\Skill;
use Illuminate\Support\Collection;

/**
 * Jurus yang dipanggil pengguna dengan "/Nama jurus" di awal pesan. Pesannya disimpan apa adanya.
 */
class SkillCall
{
    public static function in(string $text): ?Skill
    {
        if (! str_starts_with(ltrim($text), '/')) {
            return null;
        }

        return self::longestFirst(Skill::query()->get())
            ->first(fn (Skill $skill): bool => preg_match('~^\s*'.self::pattern($skill).'~iu', $text) === 1);
    }

    /** Penjelasan kalau jurus yang dipanggil tidak boleh diketahui model ini. */
    public static function problemFor(string $text, ProviderModel $model): ?string
    {
        $skill = self::in($text);

        return $skill?->local_only && ! $model->provider->is_local
            ? "Jurus \"{$skill->name}\" hanya untuk model lokal. Pilih model lokal untuk memakainya."
            : null;
    }

    /** Pesan lama bisa memuat nama jurus khusus lokal. Model online tidak perlu mengetahuinya. */
    public static function hideLocal(string $text): string
    {
        if (! str_contains($text, '/')) {
            return $text;
        }

        return self::longestFirst(Skill::query()->where('local_only', true)->get())
            ->reduce(fn (string $text, Skill $skill): string => preg_replace('~'.self::pattern($skill).'~iu', '/(jurus khusus lokal)', $text) ?? $text, $text);
    }

    /**
     * @param  Collection<int, Skill>  $skills
     * @return Collection<int, Skill>
     */
    private static function longestFirst(Collection $skills): Collection
    {
        return $skills->sortByDesc(fn (Skill $skill): int => mb_strlen($skill->name));
    }

    /** Namanya harus utuh: "/Rapikan Unduhanku" bukan panggilan untuk "Rapikan Unduhan". */
    private static function pattern(Skill $skill): string
    {
        return '/'.str_replace(' ', '\s+', preg_quote($skill->name, '~')).'(?![\p{L}\p{N}])';
    }
}
