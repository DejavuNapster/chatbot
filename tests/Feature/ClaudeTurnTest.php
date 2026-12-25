<?php

namespace Tests\Feature;

use App\Chat\SendMessage;
use App\Models\Command;
use App\Models\Upload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\ConversationMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesClaude;
use Tests\Concerns\MakesCommands;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class ClaudeTurnTest extends TestCase
{
    use FakesClaude;
    use MakesCommands;
    use RunsTurns;

    private const DATE = ['alat', 'jalankan_perintah', ['perintah' => 'Get-Date', 'tujuan' => 'Melihat jam.']];

    private const SEARCH = ['alat', 'cari_percakapan', ['kata_kunci' => 'pompa']];

    public function test_jawaban_mengalir_dan_tersimpan_tanpa_menghubungi_layanan_lain(): void
    {
        $this->fakeClaude(['giliran' => [[['Halo', ' juga']]]]);

        $events = $this->send('Halo "100%" & <b>', model: $this->claudeModel());

        $this->assertSame(['Halo', ' juga'], array_values(array_filter(array_column($events, 'delta'))));
        $this->assertSame('done', last($events)['type']);
        $this->assertSame(['Halo "100%" & <b>'], $this->claudeQuestions());
        $answer = ConversationMessage::query()->where('role', 'assistant')->sole();
        $this->assertSame(['Halo juga', MessageStatus::Completed, 'claude-a'], [$answer->content, $answer->status, $answer->meta['model']]);
        $this->assertSame([false], $this->claudeReceived('petunjukMasihAda')->all());
        $this->assertClaudeCleanedUp();
        Http::assertNothingSent();
    }

    public function test_programnya_dijalankan_tanpa_alat_bawaan_dan_tanpa_rahasia_aplikasi(): void
    {
        $this->fakeClaude(['giliran' => [['Halo']]]);
        putenv('ANTHROPIC_API_KEY=kunci-berbayar');

        try {
            $this->send('Halo', model: $this->claudeModel());
        } finally {
            putenv('ANTHROPIC_API_KEY');
        }

        $arguments = $this->claudeReceived('argumen')->sole();
        foreach (['--tools=', '--restricted', '--setting-sources=', '--strict-mcp-config', '--no-session-persistence', '--disable-slash-commands'] as $flag) {
            $this->assertContains($flag, $arguments);
        }
        $this->assertSame(['dontAsk', 'mcp__chatbot__*', 'claude-a'], array_map(
            fn (string $flag): string => $arguments[array_search($flag, $arguments, true) + 1],
            ['--permission-mode', '--allowedTools', '--model'],
        ));
        $environment = $this->claudeReceived('lingkungan')->sole();
        $this->assertNotContains('ANTHROPIC_API_KEY', $environment);
        $this->assertNotContains('APP_KEY', $environment);
        $this->assertContains('CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC', $environment);
    }

    public function test_alat_berjalan_di_aplikasi_dan_hasilnya_dikirim_kembali(): void
    {
        $this->fakeClaude(['giliran' => [['Pompanya merek Tirtajaya.'], [['Saya cari.', self::SEARCH], 'Mereknya Tirtajaya.']]]);
        $model = $this->claudeModel();
        $this->send('Apa merek pompa saya?', model: $model);

        $events = $this->send('Ingat pompa saya?', model: $model);

        $this->assertStringContainsString('Tirtajaya', $this->claudeReceived('hasilAlat')->sole());
        $this->assertContains('Mencari percakapan lama…', array_column($events, 'activity'));
        $answer = ConversationMessage::query()->where('role', 'assistant')->orderByDesc('id')->first();
        $this->assertSame("Saya cari.\n\nMereknya Tirtajaya.", $answer->content);
        $this->assertSame(['Saya cari.', 'Mereknya Tirtajaya.'], array_column($answer->steps, 'content'));
    }

    public function test_riwayat_ikut_dikirim_dan_jawaban_rahasia_ditahan(): void
    {
        $this->fakeClaude(['giliran' => [['Pertama.'], ['Kedua.']]]);
        $model = $this->claudeModel();
        $percakapan = $this->send('Satu', model: $model)[0]['conversation_id'];
        ConversationMessage::query()->where('role', 'assistant')->sole()->update(['meta' => ['secret' => true]]);

        $this->send('Dua', ['conversation_id' => $percakapan], $model);

        $question = $this->claudeQuestions()[1];
        $this->assertStringContainsString("[Pengguna]\nSatu", $question);
        $this->assertStringContainsString("[Kamu]\n(Jawaban ini memakai data yang hanya boleh dibaca model lokal", $question);
        $this->assertStringNotContainsString('Pertama.', $question);
        $this->assertStringEndsWith("[Pengguna]\nDua", $question);
    }

    public function test_gambar_dan_isi_dokumen_ikut_dikirim(): void
    {
        Storage::fake(Upload::DISK);
        $this->fakeClaude(['giliran' => [['Merah.']]]);
        $uploads = [
            $this->postJson('/uploads', ['file' => UploadedFile::fake()->image('foto.png', 4, 4)])->json('id'),
            $this->postJson('/uploads', ['file' => UploadedFile::fake()->createWithContent('catatan.txt', 'isi catatan')])->json('id'),
        ];

        $this->send('Apa ini?', ['upload_ids' => $uploads], $this->claudeModel());

        $content = $this->claudeReceived('pesan')->sole();
        $this->assertSame(['image', 'text'], array_column($content, 'type'));
        $this->assertSame('image/png', $content[0]['source']['media_type']);
        $this->assertSame(Upload::query()->where('kind', Upload::IMAGE)->sole()->toAttachment()->content(), base64_decode($content[0]['source']['data']));
        $this->assertStringContainsString('isi catatan', $content[1]['text']);
    }

    public function test_perintah_menunggu_persetujuan_lalu_jawabannya_dilanjutkan_di_proses_baru(): void
    {
        $this->fakeClaude(['giliran' => [
            [['Saya periksa.', self::SEARCH], [self::DATE, self::SEARCH], 'Tidak sampai.'],
            ['Sekarang jam sembilan.'],
        ]]);
        $this->fakePowerShell('jam-sembilan');
        $this->allowCommands();
        $percakapan = $this->send('Jam berapa?', model: $this->claudeModel())[0]['conversation_id'];

        $answer = ConversationMessage::query()->where('role', 'assistant')->sole();
        $this->assertSame(['Saya periksa.', MessageStatus::Paused], [$answer->content, $answer->status]);
        $this->assertCount(1, $this->claudeReceived('hasilAlat'));
        $this->assertClaudeCleanedUp();
        $command = Command::query()->sole();
        $this->assertSame([$answer->id, 'Get-Date'], [$command->message_id, $command->command]);

        $this->postJson("/commands/{$command->id}/run")->assertNoContent();
        $this->postJson("/commands/{$command->id}/share", ['share' => true])->assertNoContent();
        $this->events($this->postJson("/c/{$percakapan}/resume"));

        $question = $this->claudeQuestions()[1];
        $this->assertStringContainsString("[Pengguna]\nJam berapa?", $question);
        $this->assertStringContainsString("[Kamu]\nSaya periksa.", $question);
        $this->assertStringContainsString('[Kamu memanggil alat jalankan_perintah]', $question);
        $this->assertStringContainsString('[Hasil alat jalankan_perintah]', $question);
        $this->assertStringContainsString('jam-sembilan', $question);
        $answer->refresh();
        $this->assertSame(["Saya periksa.\n\nSekarang jam sembilan.", MessageStatus::Completed], [$answer->content, $answer->status]);
        $this->assertSame(['cari_percakapan', 'jalankan_perintah'], collect($answer->steps)->pluck('tool_calls')->collapse()->pluck('name')->all());
        $this->get("/c/{$percakapan}")->assertInertia(fn (Assert $page) => $page->where('messages.1.can_resume', false));
    }

    public function test_jawaban_yang_dilanjutkan_bisa_dijeda_lagi(): void
    {
        $this->fakeClaude(['giliran' => [[['Pertama.', self::DATE]], [['Kedua.', self::DATE]], ['Selesai.']]]);
        $this->fakePowerShell('jam-sembilan');
        $this->allowCommands();
        $percakapan = $this->send('Jam berapa?', model: $this->claudeModel())[0]['conversation_id'];

        foreach ([MessageStatus::Paused, MessageStatus::Completed] as $status) {
            $command = Command::query()->orderByDesc('id')->first();
            $this->postJson("/commands/{$command->id}/run")->assertNoContent();
            $this->postJson("/commands/{$command->id}/share", ['share' => false])->assertNoContent();
            $this->events($this->postJson("/c/{$percakapan}/resume"));

            $this->assertSame($status, ConversationMessage::query()->where('role', 'assistant')->sole()->status);
        }

        $this->assertSame("Pertama.\n\nKedua.\n\nSelesai.", ConversationMessage::query()->where('role', 'assistant')->sole()->content);
        $this->assertCount(2, $this->executed());
        // Hasilnya tidak dikirim tanpa izin pengguna.
        $this->assertStringNotContainsString('jam-sembilan', implode("\n", $this->claudeQuestions()));
        $this->assertSame(2, substr_count($this->claudeQuestions()[2], '[Hasil alat jalankan_perintah]'));
    }

    public function test_alat_di_luar_aplikasi_menghentikan_jawaban_sebelum_ada_yang_berjalan(): void
    {
        $this->fakeClaude(['alatTambahan' => ['Bash'], 'giliran' => [[[self::SEARCH], 'Tidak sampai.']]]);

        $events = $this->send('Halo', model: $this->claudeModel());

        $this->assertSame('Alat Claude Code berbeda dari alat aplikasi ini, jadi jawabannya dihentikan.', last($events)['message']);
        $this->assertCount(0, $this->claudeReceived('hasilAlat'));
        $this->assertClaudeCleanedUp();
    }

    public function test_alat_habis_setelah_sepuluh_langkah(): void
    {
        $this->fakeClaude(['giliran' => [[...array_fill(0, 10, [self::SEARCH]), 'Selesai.']]]);

        $this->send('Cari terus', model: $this->claudeModel());

        $results = $this->claudeReceived('hasilAlat');
        $this->assertCount(10, $results);
        $this->assertStringNotContainsString('Alat tidak bisa dipakai lagi', $results[8]);
        $this->assertStringContainsString('Alat tidak bisa dipakai lagi', $results[9]);
        $this->assertSame('12', $this->claudeReceived('argumen')->map(fn (array $arguments): string => $arguments[array_search('--max-turns', $arguments, true) + 1])->sole());
    }

    public function test_model_tanpa_alat_tidak_mendapat_server_alat(): void
    {
        $this->fakeClaude(['giliran' => [['Halo']]]);
        $model = $this->claudeModel();
        $model->update(['supports_tools' => false]);

        $this->assertSame('done', last($this->send('Halo', model: $model))['type']);

        $this->assertNotContains('--allowedTools', $this->claudeReceived('argumen')->sole());
    }

    public function test_stop_berlaku_walaupun_claude_sedang_diam(): void
    {
        $this->fakeClaude(['giliran' => [[['Satu', ['diam' => 30], ' dua']]]]);
        $startedAt = microtime(true);
        $types = [];

        foreach (app(SendMessage::class)->handle($this->pendingTurn('Hitung', $this->claudeModel())) as $event) {
            $types[] = $event['type'];
            $turnId ??= $event['turn_id'];

            if ($event['type'] === 'progress') {
                $this->post("/turns/{$turnId}/stop")->assertNoContent();
            }
        }

        $this->assertSame('stopped', last($types));
        $this->assertLessThan(15, microtime(true) - $startedAt);
        $this->assertSame('Satu', ConversationMessage::query()->where('role', 'assistant')->sole()->content);
        $this->assertClaudeCleanedUp();
    }

    public function test_stop_di_tengah_kalimat_menghapus_proses_dan_file_petunjuknya(): void
    {
        $this->fakeClaude(['giliran' => [[[['diam' => 1.5], 'Satu', ['diam' => 1.5], ' dua', ['diam' => 30]]]]]);

        foreach (app(SendMessage::class)->handle($this->pendingTurn('Hitung', $this->claudeModel())) as $event) {
            $turnId ??= $event['turn_id'];

            if ($event['type'] === 'text') {
                $this->post("/turns/{$turnId}/stop")->assertNoContent();
            }
        }

        $this->assertSame('stopped', $event['type']);
        $this->assertClaudeCleanedUp();
    }

    public function test_diam_melewati_batas_waktu_dianggap_gagal(): void
    {
        config(['chat.request_timeout' => 1]);
        $this->fakeClaude(['giliran' => [[[['diam' => 30]]]]]);

        $this->assertSame('Claude Code berhenti sebelum jawabannya selesai. Coba lagi.', last($this->send('Halo', model: $this->claudeModel()))['message']);
        $this->assertClaudeCleanedUp();
    }

    /**
     * @param  list<mixed>  $step
     */
    #[DataProvider('failures')]
    public function test_kegagalan_dijelaskan_tanpa_pindah_model(array $step, string $message): void
    {
        $this->travelTo('2026-12-25 10:00:00');
        $this->fakeClaude(['giliran' => [[$step]]]);

        $events = $this->send('Halo', model: $this->claudeModel());

        $this->assertSame(['failed', $message], [last($events)['type'], last($events)['message']]);
        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{list<mixed>, string}>
     */
    public static function failures(): array
    {
        $failure = fn (string $category, string $text = 'gagal'): array => [
            ['kejadian' => ['type' => 'assistant', 'error' => $category]],
            ['kejadian' => ['type' => 'result', 'subtype' => 'success', 'is_error' => true, 'result' => $text]],
        ];
        $limit = fn (string $time): array => ['kejadian' => ['type' => 'rate_limit_event', 'rate_limit_info' => ['status' => 'rejected', 'resetsAt' => strtotime("{$time} Asia/Singapore")]]];

        return [
            'login berakhir' => [$failure('authentication_failed'), 'Claude Code tidak sedang login dengan langganan Claude. Login lagi lewat halaman Model.'],
            'jatah habis hari ini' => [[$limit('2026-12-25 15:05'), ...$failure('rate_limit')], 'Jatah langganan Claude Anda habis. Pulih hari ini pukul 15.05. Tunggu atau ganti model.'],
            'jatah habis lain hari' => [[$limit('2026-12-28 09:00'), ...$failure('rate_limit')], 'Jatah langganan Claude Anda habis. Pulih Senin, 28 Desember pukul 09.00. Tunggu atau ganti model.'],
            'jatah habis tanpa waktu' => [$failure('rate_limit'), 'Jatah langganan Claude Anda habis. Tunggu atau ganti model.'],
            'model tidak ada' => [$failure('model_not_found'), 'Model claude-a tidak tersedia di langganan Anda. Ambil ulang daftar model di halaman Model.'],
            'server sibuk' => [$failure('overloaded'), 'Server Claude sedang sibuk. Coba lagi sebentar lagi.'],
            'terlalu panjang' => [$failure('invalid_request', 'Prompt is too long'), 'Obrolan ini terlalu panjang untuk model claude-a. Mulai obrolan baru atau pilih model lain.'],
            'mati mendadak' => [[['berhenti' => 3]], 'Claude Code berhenti sebelum jawabannya selesai. Coba lagi.'],
        ];
    }

    public function test_login_tanpa_langganan_tidak_dipakai(): void
    {
        $this->fakeClaude(['akun' => ['tokenSource' => 'none'], 'giliran' => [['Halo']]]);

        $this->assertSame('Claude Code tidak sedang login dengan langganan Claude. Login lagi lewat halaman Model.', last($this->send('Halo', model: $this->claudeModel()))['message']);

        $this->assertCount(0, $this->claudeReceived('pesan'));
    }

    public function test_program_yang_tidak_ada_dijelaskan(): void
    {
        $this->fakeClaude();
        config(['chat.claude.command' => []]);

        $this->assertSame('Claude Code tidak ditemukan di PC ini. Hubungkan lagi lewat halaman Model.', last($this->send('Halo', model: $this->claudeModel()))['message']);
    }
}
