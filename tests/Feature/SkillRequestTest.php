<?php

namespace Tests\Feature;

use App\Skills\SkillRequest;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SkillRequestTest extends TestCase
{
    #[DataProvider('requests')]
    public function test_permintaan_skill_dikenali(string $text): void
    {
        $this->assertTrue(SkillRequest::in($text, ['Rapikan Unduhan']));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function requests(): array
    {
        return self::named([
            'Jadikan ini skill.', 'jadikan skill', 'jadikan ini jurus', 'Jadiin skill dong', 'Jadikan langkah-langkah yang tadi sebagai skill baru',
            'Sudah bagus. Simpan sebagai skill', 'simpan cara kerja ini ke dalam skill', 'Buatkan skill untuk membalas keluhan pelanggan', 'Buat satu skill baru',
            'bikin skill buat rangkum rapat', 'Ubah skill-nya, PDF biarkan', 'Ubah skillnya', 'perbarui skill tadi', 'Tambahkan ke skill ini: jangan pindahkan PDF',
            'skill tadi tolong diubah, maksimal dua kalimat', 'Skill-nya perlu diperbaiki', 'Di skill Rapikan Unduhan, PDF jangan dipindah',
        ]);
    }

    #[DataProvider('otherUses')]
    public function test_kata_skill_dalam_arti_kemampuan_bukan_permintaan(string $text): void
    {
        $this->assertFalse(SkillRequest::in($text, ['Rapikan Unduhan']));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherUses(): array
    {
        return self::named([
            'Skill apa saja yang perlu saya tulis di CV untuk melamar jadi admin gudang?', 'Bagaimana cara meningkatkan skill komunikasi saya?',
            'Buatkan daftar skill untuk lowongan kerja kasir.', 'Buat jadwal latihan seminggu untuk mengasah skill menggambar.', 'Di game RPG, skill api atau skill es yang lebih kuat?',
            'Tulis skill apa saja yang dibutuhkan kasir', 'Simpan daftar skill kandidat ini ke file', 'Skill saya yang perlu diperbaiki apa?', 'Jurus silat apa yang paling sulit?',
            "Buat laporan singkat.\nSkill saya masih kurang.", 'Rapikan Unduhan', 'Jadikan ini tabel',
        ]);
    }

    /**
     * @param  list<string>  $texts
     * @return array<string, array{string}>
     */
    private static function named(array $texts): array
    {
        return array_combine($texts, array_map(fn (string $text): array => [$text], $texts));
    }
}
