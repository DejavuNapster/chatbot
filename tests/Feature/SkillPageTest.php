<?php

namespace Tests\Feature;

use App\Models\Skill;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class SkillPageTest extends TestCase
{
    use RunsTurns;

    private const RAPIKAN = ['name' => 'Rapikan Unduhan', 'when_to_use' => 'Saat Unduhan berantakan.', 'steps' => "1. Lihat isinya.\n2. Kelompokkan."];

    public function test_halaman_skill_menampilkan_isi_dan_percakapan_asalnya(): void
    {
        $percakapan = $this->pendingTurn('Bereskan Unduhan')->conversationId;
        Skill::factory()->create([...self::RAPIKAN, 'conversation_id' => $percakapan]);
        Skill::factory()->localOnly()->create(['name' => 'Catat gaji']);

        $this->get('/skills')->assertInertia(fn (Assert $page) => $page
            ->component('Skills')
            ->where('limit', 40)
            ->has('skills', 2)
            ->where('skills.0.name', 'Catat gaji')
            ->where('skills.0.local_only', true)
            ->where('skills.0.conversation', null)
            ->where('skills.1.when_to_use', 'Saat Unduhan berantakan.')
            ->where('skills.1.steps', "1. Lihat isinya.\n2. Kelompokkan.")
            ->where('skills.1.conversation', ['id' => $percakapan, 'title' => 'Bereskan Unduhan']));
    }

    public function test_pengguna_menulis_mengubah_dan_menghapus_skill(): void
    {
        $this->post('/skills', ['name' => '  Rapikan   Unduhan ', 'when_to_use' => "Saat\nberantakan", 'steps' => "\n1. Lihat.  \r\n\r\n\r\n\r\n   - Semua file.\r\n", 'local_only' => true])->assertRedirect()->assertSessionHasNoErrors();
        $skill = Skill::query()->sole();
        $this->assertSame(
            ['Rapikan Unduhan', 'Saat berantakan', "1. Lihat.\n\n   - Semua file.", true, null],
            [$skill->name, $skill->when_to_use, $skill->steps, $skill->local_only, $skill->conversation_id],
        );

        $this->patch("/skills/{$skill->id}", [...self::RAPIKAN, 'name' => 'rapikan unduhan'])->assertSessionHasNoErrors();
        $this->patch("/skills/{$skill->id}", ['local_only' => false])->assertSessionHasNoErrors();
        $this->assertSame(['rapikan unduhan', false], [$skill->refresh()->name, $skill->local_only]);

        $this->delete("/skills/{$skill->id}")->assertRedirect();
        $this->assertModelMissing($skill);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('mistakes')]
    public function test_skill_yang_tidak_sah_ditolak_dengan_penjelasan(array $input, string $field, string $message): void
    {
        Skill::factory()->create(['name' => 'Buat Laporan']);

        $this->post('/skills', [...self::RAPIKAN, ...$input])->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('skills', 1);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function mistakes(): array
    {
        return [
            'tanpa nama' => [['name' => ' '], 'name', 'Isi nama skill-nya.'],
            'nama panjang' => [['name' => str_repeat('a', 65)], 'name', 'Nama skill maksimal 64 huruf.'],
            'nama diawali garis miring' => [['name' => '/rapikan'], 'name', 'Nama skill harus diawali huruf atau angka.'],
            'nama sudah dipakai' => [['name' => 'buat  LAPORAN'], 'name', 'Sudah ada skill dengan nama ini.'],
            'tanpa waktu' => [['when_to_use' => ''], 'when_to_use', 'Jelaskan kapan skill ini dipakai.'],
            'waktu panjang' => [['when_to_use' => str_repeat('a', 1025)], 'when_to_use', 'Kapan dipakai maksimal 1024 huruf.'],
            'tanpa langkah' => [['steps' => "\n "], 'steps', 'Isi langkahnya.'],
            'langkah panjang' => [['steps' => str_repeat('a', 20001)], 'steps', 'Langkah maksimal 20000 huruf.'],
            'langkah terlalu banyak baris' => [['steps' => implode("\n", range(1, 501))], 'steps', 'Langkah maksimal 500 baris.'],
        ];
    }

    public function test_jumlah_skill_dibatasi_tetapi_yang_ada_tetap_bisa_diubah(): void
    {
        config(['chat.skills.max_count' => 1]);
        $skill = Skill::factory()->create(['name' => 'Buat Laporan']);

        $this->post('/skills', self::RAPIKAN)->assertSessionHasErrors(['name' => 'Sudah ada 1 skill. Hapus yang tidak dipakai dulu.']);
        $this->patch("/skills/{$skill->id}", self::RAPIKAN)->assertSessionHasNoErrors();
    }

    public function test_menghapus_percakapan_tidak_menghapus_skillnya(): void
    {
        $percakapan = $this->pendingTurn()->conversationId;
        $skill = Skill::factory()->create(['conversation_id' => $percakapan]);

        $this->delete("/c/{$percakapan}")->assertRedirect();

        $this->assertNull($skill->refresh()->conversation_id);
    }
}
