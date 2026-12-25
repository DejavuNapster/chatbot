<?php

namespace App\Skills;

/**
 * Mengenali pesan yang meminta skill dibuat, disimpan, atau diubah. Kata "skill" juga berarti kemampuan, misalnya
 * "skill untuk CV", dan model lokal ikut menyusun draf kalau setiap penyebutannya dianggap permintaan.
 */
class SkillRequest
{
    /** "Jurus" adalah sebutan lama untuk skill, dan tetap dikenali. */
    public const WORDS = ['skill', 'jurus'];

    private const SKILL = '\b(?:skills?|jurus)(?:-?nya)?\b';

    /** Kata yang boleh berada di antara "buat" dan "skill". "Buat daftar skill" meminta daftar, bukan skill. */
    private const FILLERS = '(?:satu|sebuah|ini|itu|tadi|baru|lagi|saya|aku|dong|juga|yang|isi|nama|draf|langkah|ke|di|dalam|pada|dari|sebagai|jadi|menjadi)';

    private const CHANGES = '(?:buat|ubah|ganti|simpan|tambah|perbarui|perbaiki|edit|revisi|koreksi|sesuaikan|lengkapi|update)';

    /**
     * @param  list<string>  $names  nama skill yang boleh diketahui model
     */
    public static function in(string $text, array $names = []): bool
    {
        $skill = self::SKILL;
        $fillers = '(?:\s+'.self::FILLERS.'){0,4}\s+';
        $changes = self::CHANGES;

        $patterns = [
            "jadi(?:kan|in)\b[^.!?\n]{0,80}?{$skill}",
            "simpan(?:kan)?\b[^.!?\n]{0,80}?\b(?:sebagai|jadi|menjadi|ke|dalam){$fillers}?{$skill}",
            "(?:{$changes}(?:kan|in|lah)?|bikin(?:kan|in)?|susun(?:kan|lah)?|tulis(?:kan|lah)?){$fillers}{$skill}(?!\s+(?:apa|mana)\b)",
            "(?:skills?|jurus)(?:-?nya|\s+(?:ini|itu|tadi|tersebut|barusan))\b[^.!?\n]{0,60}?\bdi{$changes}",
            ...array_map(fn (string $name): string => "(?:skills?|jurus)\s+[\"“']?".str_replace(' ', '\s+', preg_quote($name, '~')).'(?![\p{L}\p{N}])', $names),
        ];

        return preg_match('~\b(?:'.implode('|', $patterns).')~iu', $text) === 1;
    }
}
