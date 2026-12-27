<?php

namespace Tests\Feature;

use App\Models\Command;
use App\Models\ProviderModel;
use App\Models\Skill;
use App\Skills\SkillCall;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Models\ConversationMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesCommands;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class SkillTurnTest extends TestCase
{
    use MakesCommands;
    use RunsTurns;

    private const ONLINE = 'openrouter.ai/*';

    #[DataProvider('calls')]
    public function test_nama_skill_dikenali_di_awal_pesan(string $text, ?string $name): void
    {
        foreach (['Rapikan', 'Rapikan Unduhan', 'C++ (cepat)'] as $known) {
            Skill::factory()->create(['name' => $known]);
        }

        $this->assertSame($name, SkillCall::in($text)?->name);
    }

    /**
     * @return array<string, array{string, ?string}>
     */
    public static function calls(): array
    {
        return [
            'nama saja' => ['/Rapikan Unduhan', 'Rapikan Unduhan'],
            'dengan catatan' => ['/rapikan  UNDUHAN, PDF biarkan', 'Rapikan Unduhan'],
            'nama terpanjang yang utuh' => ['/Rapikan Unduhanku', 'Rapikan'],
            'baris baru' => ["/Rapikan\nyang di Dokumen", 'Rapikan'],
            'tanda khusus' => ['/C++ (cepat) tolong', 'C++ (cepat)'],
            'belum selesai' => ['/Rapi', null],
            'bukan di awal' => ['tolong /Rapikan', null],
            'alamat biasa' => ['/etc/hosts itu apa?', null],
        ];
    }

    public function test_skill_yang_dipanggil_pengguna_ikut_di_petunjuk(): void
    {
        $this->skill();
        $this->fakeSteps(['Beres.', 'Sama-sama.']);

        // Berlaku juga untuk model yang tidak mendukung alat.
        $model = ProviderModel::factory()->create(['supports_tools' => false]);
        $percakapan = $this->send('/rapikan unduhan, PDF biarkan', model: $model)[0]['conversation_id'];

        $this->assertStringContainsString("Langkah skill \"Rapikan Unduhan\":\n1. Kelompokkan.", $this->sentInstructions()[0]);
        $this->assertSame('/rapikan unduhan, PDF biarkan', $this->sent()[0]['messages'][1]['content']);
        $this->get("/c/{$percakapan}")->assertInertia(fn (Assert $page) => $page
            ->where('messages.0.text', '/rapikan unduhan, PDF biarkan')
            ->where('messages.1.skills', ['Rapikan Unduhan']));

        $this->send('Terima kasih', ['conversation_id' => $percakapan], $model);

        $this->assertStringNotContainsString('1. Kelompokkan.', $this->sentInstructions()[1]);
        $this->assertStringContainsString('1. Kelompokkan.', $this->sent()[1]['messages'][1]['content']);
        $this->assertSame([], ConversationMessage::query()->orderByDesc('id')->first()->meta['skills']);
    }

    public function test_model_memilih_skill_lalu_menerima_langkahnya(): void
    {
        $this->skill();
        $this->fakeSteps([['Saya bereskan.', ['pakai_skill', ['nama' => 'rapikan unduhan']]], 'Beres.']);

        $events = $this->send('Tolong bereskan Unduhan');

        $this->assertContains('Membuka skill rapikan unduhan…', array_column($events, 'activity'));
        $this->assertStringContainsString('- Rapikan Unduhan: Saat Unduhan berantakan.', $this->sent()[0]['messages'][1]['content']);
        $this->assertStringNotContainsString('1. Kelompokkan.', $this->sent()[0]->body());
        $this->assertSame('Tolong bereskan Unduhan', ConversationMessage::query()->where('role', 'user')->sole()->content);
        $this->assertStringContainsString('1. Kelompokkan.', $this->toolReplies()[0]);
        // Tanpa kalimat ini, model menjawab koreksi dengan mengaku skill-nya sudah diperbarui.
        $this->assertStringContainsString('jangan katakan skill-nya berubah', $this->toolReplies()[0]);
        $this->get("/c/{$events[0]['conversation_id']}")->assertInertia(fn (Assert $page) => $page->where('messages.1.skills', ['Rapikan Unduhan']));
    }

    public function test_nama_yang_salah_dijawab_dengan_daftar_skill(): void
    {
        $this->skill();
        Skill::factory()->create(['name' => 'Buat laporan']);
        $this->fakeSteps([[['pakai_skill', ['nama' => 'Bersih-bersih']]], 'Baik.']);

        $percakapan = $this->send('Bersihkan')[0]['conversation_id'];

        $this->assertSame(['Skill "Bersih-bersih" tidak ada. Yang ada: Rapikan Unduhan, Buat laporan.'], $this->toolReplies());
        $this->get("/c/{$percakapan}")->assertInertia(fn (Assert $page) => $page->where('messages.1.skills', []));
    }

    public function test_model_membaca_berkas_pendukung_skill(): void
    {
        config(['chat.files.characters_per_part' => 10]);
        $skill = $this->skill();
        $skill->files()->createMany([['path' => 'scripts/isi.py', 'content' => 'print("halo")'], ['path' => 'panduan.md', 'content' => 'Panduan']]);
        $baca = fn (string $berkas, int $bagian = 1): array => [['baca_file_skill', ['nama' => 'Rapikan Unduhan', 'berkas' => $berkas, 'bagian' => $bagian]]];
        $this->fakeSteps([[['pakai_skill', ['nama' => 'Rapikan Unduhan']]], $baca('scripts/isi.py'), $baca('./scripts\\isi.py', 2), $baca('tidak-ada.md'), 'Beres.']);

        $events = $this->send('Tolong bereskan Unduhan');

        $this->assertContains('Membaca isi.py dari skill Rapikan Unduhan…', array_column($events, 'activity'));
        $replies = $this->toolReplies();
        $this->assertStringContainsString('Berkas pendukungnya: scripts/isi.py, panduan.md.', $replies[0]);
        $this->assertStringContainsString("bagian 1 dari 2]\nprint(\"hal\n", $replies[1]);
        $this->assertStringContainsString("bagian 2 dari 2]\no\")\n", $replies[2]);
        $this->assertSame('Berkas tidak-ada.md tidak ada di skill ini. Yang ada: scripts/isi.py, panduan.md.', $replies[3]);
    }

    public function test_berkas_skill_khusus_lokal_tidak_terbaca_model_online(): void
    {
        $this->skill()->files()->create(['path' => 'panduan.md', 'content' => 'Panduan']);
        Skill::factory()->localOnly()->create(['name' => 'Gaji'])->files()->create(['path' => 'gaji.md', 'content' => '7 juta']);
        $steps = [[['baca_file_skill', ['nama' => 'Gaji', 'berkas' => 'gaji.md']]], 'Selesai.'];

        $this->fakeSteps($steps, self::ONLINE);
        $this->send('Halo', model: $this->onlineModel());
        $this->assertSame(['Skill "Gaji" tidak ada. Yang ada: Rapikan Unduhan.'], $this->toolReplies());

        $this->fakeSteps($steps);
        $this->send('Halo', model: ProviderModel::factory()->create());
        $this->assertStringContainsString('7 juta', $this->toolReplies()[0]);
        $this->assertTrue(ConversationMessage::query()->orderByDesc('id')->first()->meta['secret']);
    }

    public function test_kapan_dipakai_yang_panjang_dipotong_di_daftar(): void
    {
        Skill::factory()->create(['name' => 'Panjang', 'when_to_use' => str_repeat('a', 600)]);
        $this->fakeSteps(['Halo.']);

        $this->send('Halo');

        $this->assertStringContainsString('- Panjang: '.str_repeat('a', 500)."...\n", $this->sent()[0]['messages'][1]['content']);
    }

    public function test_alat_skill_tidak_ditawarkan_kalau_belum_ada_skill(): void
    {
        $this->fakeSteps(['Halo.']);

        $this->send('Halo');

        $this->assertNotContains('pakai_skill', array_column(array_column($this->sent()->last()['tools'], 'function'), 'name'));
    }

    public function test_langkahnya_ikut_lagi_saat_jawaban_dilanjutkan(): void
    {
        $this->fakePowerShell('Senin');
        $this->allowCommands();
        $this->skill();
        $this->fakeSteps([[['jalankan_perintah', ['perintah' => 'Get-Date', 'tujuan' => 'Melihat hari.']]], 'Beres.']);

        $percakapan = $this->send('/Rapikan Unduhan')[0]['conversation_id'];
        $this->assertSame([], $this->executed());
        $this->postJson('/commands/'.Command::query()->sole()->id.'/run')->assertNoContent();
        $this->events($this->postJson("/c/{$percakapan}/resume"));

        $this->assertStringContainsString('1. Kelompokkan.', $this->sentInstructions()[1]);
        $this->get("/c/{$percakapan}")->assertInertia(fn (Assert $page) => $page
            ->where('messages.1.text', 'Beres.')
            ->where('messages.1.skills', ['Rapikan Unduhan']));
    }

    public function test_riwayat_memuat_isi_terbaru_di_pemakaian_terakhir_saja(): void
    {
        $skill = $this->skill();
        $this->fakeSteps(['Satu.', 'Dua.', 'Tiga.', 'Empat.']);
        $percakapan = $this->send('/Rapikan Unduhan')[0]['conversation_id'];
        $this->send('/Rapikan Unduhan lagi', ['conversation_id' => $percakapan]);
        $skill->update(['steps' => '1. Hapus duplikat.']);

        $this->send('Yang gambar jangan', ['conversation_id' => $percakapan]);

        $messages = $this->sent()->last()['messages'];
        $this->assertSame(['system', 'user', 'assistant', 'user', 'assistant', 'tool', 'assistant', 'user'], array_column($messages, 'role'));
        $this->assertSame('pakai_skill', $messages[4]['tool_calls'][0]['function']['name']);
        $this->assertStringContainsString('1. Hapus duplikat.', $messages[5]['content']);

        $skill->delete();
        $this->send('Terima kasih', ['conversation_id' => $percakapan]);

        $this->assertStringNotContainsString('Hapus duplikat', json_encode($this->sent()->last()['messages']));
        $this->get("/c/{$percakapan}")->assertInertia(fn (Assert $page) => $page->where('messages.3.skills', ['Rapikan Unduhan']));
    }

    public function test_skill_khusus_lokal_tidak_pernah_dikirim_ke_model_online(): void
    {
        Skill::factory()->localOnly()->create(['name' => 'Catat Gaji', 'when_to_use' => 'Saat gajian.', 'steps' => '1. Tulis 7 juta.']);
        $local = ProviderModel::factory()->create();
        $online = $this->onlineModel();
        $this->fakeSteps(['Sudah dicatat 7 juta.', 'Halo.', [['pakai_skill', ['nama' => 'Catat Gaji']]], 'Selesai.']);
        $this->fakeSteps(['Baik.', [['cari_percakapan', ['kata_kunci' => 'catat gaji']]], 'Tidak ketemu.'], self::ONLINE);

        $percakapan = $this->send('/catat gaji bulan ini', model: $local)[0]['conversation_id'];
        $this->assertTrue(ConversationMessage::query()->orderByDesc('id')->first()->meta['secret']);
        $this->send('Lanjut', ['conversation_id' => $percakapan], $online);
        $this->send('Apa yang saya catat?', model: $online);

        $sent = json_encode($this->sent()->filter(fn ($request): bool => str_contains($request->url(), 'openrouter'))->map->data()->values(), JSON_UNESCAPED_SLASHES);
        $this->assertStringContainsString('/(skill khusus lokal) bulan ini', $sent);
        foreach (['catat gaji bulan', 'Saat gajian', '7 juta', 'pakai_skill'] as $secret) {
            $this->assertStringNotContainsStringIgnoringCase($secret, $sent);
        }

        // Dipilih sendiri oleh model lokal juga menahan jawabannya.
        $this->send('Halo', model: $local);
        $this->send('Gajian nih', model: $local);
        $this->assertTrue(ConversationMessage::query()->orderByDesc('id')->first()->meta['secret']);
    }

    public function test_skill_khusus_lokal_tidak_bisa_dipanggil_untuk_model_online(): void
    {
        Skill::factory()->localOnly()->create(['name' => 'Catat Gaji']);
        $online = $this->onlineModel();
        $problem = 'Skill "Catat Gaji" hanya untuk model lokal. Pilih model lokal untuk memakainya.';

        $this->postJson('/turns', ['model_id' => $online->id, 'text' => '/catat gaji'])->assertJsonValidationErrors(['text' => $problem]);

        $this->fakeSteps([]);
        $percakapan = $this->send('/Catat Gaji', model: ProviderModel::factory()->create())[0]['conversation_id'];
        $this->postJson("/c/{$percakapan}/retry", ['model_id' => $online->id])->assertJsonValidationErrors(['model_id' => $problem]);

        $this->assertDatabaseCount('agent_conversation_messages', 2);
    }

    public function test_halaman_obrolan_menerima_daftar_skill_tanpa_langkahnya(): void
    {
        $skill = $this->skill();
        $online = $this->onlineModel();

        $this->get('/')->assertInertia(fn (Assert $page) => $page
            ->where('skills', [['id' => $skill->id, 'name' => 'Rapikan Unduhan', 'when_to_use' => 'Saat Unduhan berantakan.', 'local_only' => false]])
            ->where('models.0.id', $online->id)
            ->where('models.0.is_local', false));
    }

    private function skill(): Skill
    {
        return Skill::factory()->create(['name' => 'Rapikan Unduhan', 'when_to_use' => 'Saat Unduhan berantakan.', 'steps' => '1. Kelompokkan.']);
    }
}
