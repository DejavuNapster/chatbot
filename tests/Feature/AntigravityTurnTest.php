<?php

namespace Tests\Feature;

use App\Chat\SendMessage;
use App\Models\Command;
use App\Models\Setting;
use App\Models\Upload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\ConversationMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesAntigravity;
use Tests\Concerns\MakesCommands;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class AntigravityTurnTest extends TestCase
{
    use FakesAntigravity;
    use MakesCommands;
    use RunsTurns;

    private const DATE = ['alat', 'jalankan_perintah', ['perintah' => 'Get-Date', 'tujuan' => 'Melihat jam.']];

    private const SEARCH = ['alat', 'cari_percakapan', ['kata_kunci' => 'pompa']];

    private const STOPPED = 'Antigravity berhenti sebelum jawabannya selesai. Coba lagi.';

    public function test_jawaban_mengalir_dan_tersimpan_lalu_sesinya_dihapus(): void
    {
        $this->fakeAntigravity(['giliran' => [[['Halo', ' juga']]]]);

        $events = $this->send('Halo "100%" & <b>', model: $this->geminiModel());

        $this->assertSame(['Halo', ' juga'], collect($events)->where('type', 'text')->pluck('delta')->all());
        $this->assertSame('done', last($events)['type']);
        $this->assertSame(['Halo "100%" & <b>'], $this->antigravityQuestions());
        $this->assertSame(['gemini-a-high'], $this->antigravityReceived('model')->all());
        $answer = ConversationMessage::query()->where('role', 'assistant')->sole();
        $this->assertSame(['Halo juga', MessageStatus::Completed, 'gemini-a-high'], [$answer->content, $answer->status, $answer->meta['model']]);
        $this->assertAntigravityCleanedUp();
        Http::assertNothingSent();
    }

    public function test_programnya_dijalankan_dengan_agen_aplikasi_dan_tanpa_rahasia(): void
    {
        $this->fakeAntigravity(['giliran' => [['Halo']]]);
        putenv('GEMINI_API_KEY=kunci-berbayar');

        try {
            $this->send('Halo', model: $this->geminiModel());
        } finally {
            putenv('GEMINI_API_KEY');
        }

        $arguments = $this->antigravityReceived('argumen')->sole();
        $this->assertSame(['acp', '--process-per-session', '--disable-telemetry', '--agent', 'chatbot', '--log-file'], array_slice($arguments, 0, 6));
        $this->assertStringStartsWith($this->antigravityFolder, $arguments[6]);
        $this->assertStringContainsString('excludeDefaultComponents: true', $this->antigravityReceived('agen')->sole());
        $session = $this->antigravityReceived('sesi')->sole();
        // Agennya dibaca dari folder prosesnya, jadi harus sama dengan folder sesinya.
        $this->assertSame($session['cwd'], $this->antigravityReceived('folderKerja')->sole());
        $this->assertNotEmpty($session['_meta']['antigravity']['systemPrompt']['append']);
        $this->assertTrue($this->antigravityReceived('alat')->sole()[0]['_meta']['antigravity/alwaysLoad']);
        $environment = $this->antigravityReceived('lingkungan')->sole();
        $this->assertNotContains('GEMINI_API_KEY', $environment);
        $this->assertNotContains('APP_KEY', $environment);
    }

    public function test_alat_berjalan_di_aplikasi_dan_hasilnya_dikirim_kembali(): void
    {
        $this->fakeAntigravity(['giliran' => [['Pompanya merek Tirtajaya.'], [['Saya cari.', self::SEARCH, self::SEARCH], [self::SEARCH], 'Mereknya Tirtajaya.']]]);
        $model = $this->geminiModel();
        $this->send('Apa merek pompa saya?', model: $model);

        $events = $this->send('Ingat pompa saya?', model: $model);

        $this->assertCount(3, $this->antigravityReceived('hasilAlat'));
        $this->assertStringContainsString('Tirtajaya', $this->antigravityReceived('hasilAlat')[0]);
        $this->assertContains('Mencari percakapan lama…', array_column($events, 'activity'));
        $answer = ConversationMessage::query()->where('role', 'assistant')->orderByDesc('id')->first();
        $this->assertSame("Saya cari.\n\nMereknya Tirtajaya.", $answer->content);
        $this->assertSame([2, 1, 0], array_map(fn (array $step): int => count($step['tool_calls']), $answer->steps));
        $this->assertSame(['kata_kunci' => 'pompa'], $answer->steps[0]['tool_calls'][0]['arguments']);
        $this->assertAntigravityCleanedUp();
    }

    public function test_perintah_antigravity_di_pesan_pengguna_tidak_dijalankan(): void
    {
        $this->fakeAntigravity(['giliran' => [['Itu perintah.']]]);

        $this->send('/compact', model: $this->geminiModel());

        // Antigravity hanya melihat awal pesannya.
        $this->assertStringStartsWith('(Catatan aplikasi:', $this->antigravityReceived('pesan')->sole()[0]['text']);
        $this->assertSame(['/compact'], $this->antigravityQuestions());
    }

    public function test_gambar_ikut_dikirim(): void
    {
        Storage::fake(Upload::DISK);
        $this->fakeAntigravity(['giliran' => [['Merah.']]]);
        $upload = $this->postJson('/uploads', ['file' => UploadedFile::fake()->image('foto.png', 4, 4)])->json('id');

        $this->send('Apa ini?', ['upload_ids' => [$upload]], $this->geminiModel());

        $content = $this->antigravityReceived('pesan')->sole();
        $this->assertSame(['text', 'image', 'text'], array_column($content, 'type'));
        $this->assertSame('image/png', $content[1]['mimeType']);
        $this->assertSame(Upload::query()->sole()->toAttachment()->content(), base64_decode($content[1]['data']));
    }

    public function test_perintah_menunggu_persetujuan_lalu_jawabannya_dilanjutkan_di_proses_baru(): void
    {
        $this->fakeAntigravity(['giliran' => [
            [['Saya periksa.', self::SEARCH], [self::DATE, self::SEARCH], 'Tidak sampai.'],
            ['Sekarang jam sembilan.'],
        ]]);
        $this->fakePowerShell('jam-sembilan');
        $this->allowCommands();
        $percakapan = $this->send('Jam berapa?', model: $this->geminiModel())[0]['conversation_id'];

        $answer = ConversationMessage::query()->where('role', 'assistant')->sole();
        $this->assertSame(['Saya periksa.', MessageStatus::Paused], [$answer->content, $answer->status]);
        $this->assertCount(1, $this->antigravityReceived('hasilAlat'));
        $this->assertCount(0, $this->executed());
        $this->assertAntigravityCleanedUp();
        $command = Command::query()->sole();
        $this->assertSame([$answer->id, 'Get-Date'], [$command->message_id, $command->command]);

        $this->postJson("/commands/{$command->id}/run")->assertNoContent();
        $this->postJson("/commands/{$command->id}/share", ['share' => true])->assertNoContent();
        $this->events($this->postJson("/c/{$percakapan}/resume"));

        $this->assertStringContainsString('jam-sembilan', $this->antigravityQuestions()[1]);
        $this->assertSame(["Saya periksa.\n\nSekarang jam sembilan.", MessageStatus::Completed], [$answer->refresh()->content, $answer->status]);
    }

    public function test_alat_di_luar_aplikasi_ditolak_dan_jawabannya_dihentikan(): void
    {
        $this->fakeAntigravity(['giliran' => [[['Saya baca.', ['alatLain' => 'read_file']], 'Tidak sampai.']]]);

        $events = $this->send('Halo', model: $this->geminiModel());

        $this->assertSame('Gemini mencoba memakai alat di luar aplikasi ini, jadi jawabannya dihentikan. Coba lagi.', last($events)['message']);
        $this->assertCount(0, $this->antigravityReceived('hasilAlat'));
        $this->assertAntigravityCleanedUp();
    }

    public function test_permintaan_lain_dari_antigravity_ditolak(): void
    {
        $this->fakeAntigravity(['giliran' => [[[['minta' => 'fs/read_text_file'], 'Selesai.']]]]);

        $this->assertSame('done', last($this->send('Halo', model: $this->geminiModel()))['type']);

        $this->assertSame([-32601], $this->antigravityReceived('jawabanPermintaan')->all());
    }

    public function test_alat_habis_setelah_sepuluh_langkah(): void
    {
        $this->fakeAntigravity(['giliran' => [[...array_fill(0, 10, [self::SEARCH]), 'Selesai.'], array_fill(0, 14, [self::SEARCH])]]);
        $model = $this->geminiModel();

        $this->assertSame('done', last($this->send('Cari terus', model: $model))['type']);

        $results = $this->antigravityReceived('hasilAlat');
        $this->assertCount(10, $results);
        $this->assertStringNotContainsString('Alat tidak bisa dipakai lagi', $results[8]);
        $this->assertStringContainsString('Alat tidak bisa dipakai lagi', $results[9]);

        // Yang tetap memanggil alat setelah itu dihentikan.
        $this->assertSame(self::STOPPED, last($this->send('Cari lagi', model: $model))['message']);
        $this->assertCount(10 + 12, $this->antigravityReceived('hasilAlat'));
    }

    public function test_model_tanpa_alat_tidak_mendapat_server_alat(): void
    {
        $this->fakeAntigravity(['giliran' => [['Halo']]]);
        $model = $this->geminiModel();
        $model->update(['supports_tools' => false]);

        $this->assertSame('done', last($this->send('Halo', model: $model))['type']);

        $this->assertSame([], $this->antigravityReceived('sesi')->sole()['mcpServers']);
    }

    public function test_stop_di_tengah_kalimat_menghapus_proses_dan_sesinya(): void
    {
        $this->fakeAntigravity(['giliran' => [[[['diam' => 1.5], 'Satu', ['diam' => 1.5], ' dua', ['diam' => 30]]]]]);
        $types = [];

        foreach (app(SendMessage::class)->handle($this->pendingTurn('Hitung', $this->geminiModel())) as $event) {
            $types[] = $event['type'];
            $turnId ??= $event['turn_id'];

            if ($event['type'] === 'text') {
                $this->post("/turns/{$turnId}/stop")->assertNoContent();
            }
        }

        $this->assertSame('stopped', last($types));
        $this->assertSame('Satu', ConversationMessage::query()->where('role', 'assistant')->sole()->content);
        $this->assertAntigravityCleanedUp();
    }

    public function test_sisa_sesi_dari_proses_yang_mati_mendadak_dihapus(): void
    {
        $this->fakeAntigravity(['giliran' => [['Halo']]]);
        $lama = '11111111-1111-4111-8111-111111111111';
        $milikPengguna = '22222222-2222-4222-8222-222222222222';
        File::ensureDirectoryExists($this->antigravityFolder.'/app/jawaban-lama');
        File::put($this->antigravityFolder."/app/sesi-{$lama}", '');
        File::ensureDirectoryExists($this->antigravityFolder."/data/brain/{$lama}");
        File::ensureDirectoryExists($this->antigravityFolder."/data/brain/{$milikPengguna}");

        $this->send('Halo', model: $this->geminiModel());

        $this->assertSame([$milikPengguna], array_map(basename(...), File::glob($this->antigravityFolder.'/data/brain/*')));
        $this->assertSame([], [...File::glob($this->antigravityFolder.'/app/sesi-*'), ...File::glob($this->antigravityFolder.'/app/jawaban-*')]);
    }

    public function test_versi_baru_diperiksa_sekali_sebelum_menerima_pesan(): void
    {
        $this->fakeAntigravity(['giliran' => [['Tidak ada.'], ['Halo'], ['Hai']]], isChecked: false);
        $model = $this->geminiModel();

        $this->assertSame('done', last($this->send('Rahasia saya', model: $model))['type']);
        $this->send('Lagi', model: $model);

        $this->assertSame('1.6.4', Setting::checkedAntigravity());
        $this->assertSame(['gemini-a-low', 'gemini-a-high', 'gemini-a-high'], $this->antigravityReceived('model')->all());
        $this->assertStringNotContainsString('Rahasia', json_encode($this->antigravityReceived('pesan')[0]));
        $this->assertSame([], $this->antigravityReceived('sesi')[0]['mcpServers']);
        $this->assertAntigravityCleanedUp();
    }

    /**
     * @param  array<string, mixed>  $script
     */
    #[DataProvider('leaks')]
    public function test_versi_yang_memuat_hal_lain_tidak_menerima_pesan(array $script): void
    {
        $this->fakeAntigravity(['giliran' => [[['Tidak ada.']]], ...$script], isChecked: false);

        $events = $this->send('Rahasia saya', model: $this->geminiModel());

        $this->assertSame('Antigravity versi 1.6.4 memuat alat atau petunjuk di luar aplikasi ini, jadi belum dipakai.', last($events)['message']);
        $this->assertCount(1, $this->antigravityReceived('pesan'));
        $this->assertNull(Setting::checkedAntigravity());
        $this->assertAntigravityCleanedUp();
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function leaks(): array
    {
        return [
            'aturan lain' => [['bocor' => true]],
            'alat lain' => [['giliran' => [[[['alatLain' => 'read_file']], 'Tidak ada.']]]],
            'petunjuk bawaan' => [['token' => 14_000]],
        ];
    }

    /**
     * @param  array<string, mixed>  $script
     */
    #[DataProvider('failures')]
    public function test_kegagalan_dijelaskan_tanpa_pindah_model(array $script, string $message): void
    {
        $this->travelTo('2026-12-26 10:00:00');
        $this->fakeAntigravity($script);

        $events = $this->send('Halo', model: $this->geminiModel());

        $this->assertSame(['failed', $message], [last($events)['type'], last($events)['message']]);
        // Kalau kuotanya ditanyakan selagi sesinya masih ada, Antigravity menyimpan awal pesannya.
        $this->assertSame(0, $this->antigravityReceived('sesiSaatMemeriksaKuota')->sum());
        $this->assertAntigravityCleanedUp();
        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function failures(): array
    {
        $signedOut = 'Antigravity tidak sedang login dengan akun Google. Login lagi lewat halaman Model.';
        $usedUp = [[0.8, '2026-12-26T12:00:00Z'], [0, '2026-12-28T01:00:00Z']];

        return [
            'belum login' => [['status' => null], $signedOut],
            'bukan langganan' => [['paket' => null], $signedOut],
            'model tidak ada' => [['model' => ['gemini-b']], 'Model gemini-a-high tidak tersedia di langganan Anda. Ambil ulang daftar model di halaman Model.'],
            'kuota habis' => [['kuota' => $usedUp, 'giliran' => [[[['gagal' => 'quota']]]]], 'Kuota langganan Gemini Anda habis. Pulih Senin, 28 Desember pukul 09.00. Tunggu atau ganti model.'],
            'kuota habis tanpa pesan' => [['kuota' => $usedUp, 'giliran' => [[]]], 'Kuota langganan Gemini Anda habis. Pulih Senin, 28 Desember pukul 09.00. Tunggu atau ganti model.'],
            'gagal' => [['giliran' => [[[['gagal' => 'rusak']]]]], self::STOPPED],
            'kosong' => [['giliran' => [[]]], self::STOPPED],
            'ditolak' => [['giliran' => [[['Maaf', ['akhir' => 'refusal']]]]], self::STOPPED],
            'mati mendadak' => [['giliran' => [[[['berhenti' => 3]]]]], self::STOPPED],
        ];
    }

    public function test_diam_melewati_batas_waktu_dianggap_gagal(): void
    {
        config(['chat.request_timeout' => 1]);
        $this->fakeAntigravity(['giliran' => [[[['diam' => 30]]]]]);

        $this->assertSame(self::STOPPED, last($this->send('Halo', model: $this->geminiModel()))['message']);
        $this->assertAntigravityCleanedUp();
    }

    public function test_program_yang_tidak_ada_dijelaskan(): void
    {
        $this->fakeAntigravity();
        config(['chat.antigravity.command' => []]);

        $this->assertSame('Antigravity CLI tidak ditemukan di PC ini. Hubungkan lagi lewat halaman Model.', last($this->send('Halo', model: $this->geminiModel()))['message']);
    }
}
