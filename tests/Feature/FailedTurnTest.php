<?php

namespace Tests\Feature;

use App\Ai\ProviderDriver;
use App\Models\Provider;
use App\Models\ProviderModel;
use App\Models\Upload;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class FailedTurnTest extends TestCase
{
    use RunsTurns;

    public function test_pesan_tidak_hilang_saat_server_mati(): void
    {
        Http::fake(['localhost:1234/*' => Http::failedConnection()]);
        $model = ProviderModel::factory()->create();

        $events = $this->events($this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Halo']));

        $pesan = 'Tidak bisa terhubung ke LM Studio di http://localhost:1234/v1. Pastikan servernya sudah menyala.';
        $this->assertSame(['type' => 'failed', 'message' => $pesan], end($events));
        $this->get('/c/'.Conversation::query()->sole()->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->has('messages', 2)
            ->where('messages.0.text', 'Halo')
            ->where('messages.1.status', 'failed')
            ->where('messages.1.can_retry', true)
            ->where('messages.1.error', $pesan));
    }

    public function test_teks_yang_sudah_diterima_tetap_tampil_saat_koneksi_terputus(): void
    {
        // Tidak ada finish_reason maupun [DONE], seperti server yang berhenti di tengah jalan.
        Http::fake(['localhost:1234/*' => Http::response("data: {\"choices\":[{\"index\":0,\"delta\":{\"content\":\"Baru separuh\"}}]}\n\n")]);

        $events = $this->events($this->postJson('/turns', ['model_id' => ProviderModel::factory()->create()->id, 'text' => 'Halo']));

        $this->assertSame(['type' => 'failed', 'message' => 'Jawaban dari LM Studio terputus sebelum selesai.'], end($events));
        $this->get('/c/'.Conversation::query()->sole()->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('messages.1.text', 'Baru separuh')
            ->where('messages.1.status', 'failed'));
    }

    public function test_model_yang_lama_dimuat_diberi_waktu_sebelum_dianggap_gagal(): void
    {
        $options = [];
        Http::fake(function (Request $request, array $sent) use (&$options) {
            $options = $sent;

            return Http::response('', 500);
        });

        $this->events($this->postJson('/turns', ['model_id' => ProviderModel::factory()->create()->id, 'text' => 'Halo']));

        $this->assertSame([600, 600], [$options['timeout'], $options['read_timeout']]);
    }

    public function test_coba_lagi_mengganti_giliran_gagal_beserta_lampirannya(): void
    {
        $model = ProviderModel::factory()->create();
        $upload = Upload::factory()->create(['extracted_text' => 'Isi penting']);
        $berhasil = false;
        Http::fake(function () use (&$berhasil) {
            return $berhasil
                ? Http::response("data: {\"choices\":[{\"index\":0,\"delta\":{\"content\":\"Siap\"},\"finish_reason\":\"stop\"}]}\n\ndata: [DONE]\n\n")
                : Http::response(['error' => ['message' => 'rusak']], 500);
        });

        $events = $this->events($this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Ringkas', 'upload_ids' => [$upload->id]]));
        $this->assertSame('failed', end($events)['type']);

        $berhasil = true;
        $events = $this->events($this->postJson("/c/{$events[0]['conversation_id']}/retry", ['model_id' => $model->id]));

        $this->assertSame(['type' => 'done'], end($events));
        $this->assertSame(['Ringkas', 'Siap'], ConversationMessage::query()->orderBy('id')->pluck('content')->all());
        Http::assertSent(fn (Request $request) => str_contains(collect($request['messages'])->last()['content'], 'Isi penting'));
    }

    public function test_coba_lagi_ditolak_kalau_giliran_terakhir_tidak_gagal(): void
    {
        $this->fakeOpenAiCompatible();
        $model = ProviderModel::factory()->create();
        $events = $this->events($this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Halo']));

        $this->postJson("/c/{$events[0]['conversation_id']}/retry", ['model_id' => $model->id])->assertUnprocessable();

        $this->assertSame(2, ConversationMessage::query()->count());
    }

    public function test_kredit_habis_disertai_tautan_ke_halaman_tagihan(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'Your credit balance is too low to access the Anthropic API.']], 400)]);
        $model = ProviderModel::factory()->for(Provider::factory()->cloud(ProviderDriver::Anthropic))->create();

        $this->events($this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Halo']));

        $this->get('/c/'.Conversation::query()->sole()->id)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('messages.1.help_url', 'https://platform.claude.com/spending/billing')
            ->where('messages.1.needs_settings', false));
    }

    public function test_tautan_tagihan_tidak_diberikan_untuk_alamat_lain(): void
    {
        Http::fake(['perantara.example/*' => Http::response(['error' => ['message' => 'Payment required']], 402)]);
        $provider = Provider::factory()->cloud(ProviderDriver::Anthropic)->create(['url' => 'https://perantara.example/v1']);

        $this->events($this->postJson('/turns', ['model_id' => ProviderModel::factory()->for($provider)->create()->id, 'text' => 'Halo']));

        $this->get('/c/'.Conversation::query()->sole()->id)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('messages.1.help_url', null));
    }

    public function test_server_yang_penuh_di_tengah_aliran_disebut_sibuk(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response("event: error\ndata: {\"type\":\"error\",\"error\":{\"type\":\"overloaded_error\",\"message\":\"Overloaded\"}}\n\n")]);
        $provider = Provider::factory()->cloud(ProviderDriver::Anthropic)->create(['name' => 'Claude']);

        $events = $this->events($this->postJson('/turns', ['model_id' => ProviderModel::factory()->for($provider)->create()->id, 'text' => 'Halo']));

        $this->assertSame(['type' => 'failed', 'message' => 'Server Claude sedang sibuk. Coba lagi sebentar lagi.'], end($events));
    }

    /**
     * @param  array<mixed>  $body
     */
    #[DataProvider('kesalahanPenyedia')]
    public function test_penyebab_error_dijelaskan(ProviderDriver $driver, int $status, array $body, string $expected): void
    {
        Http::fake(['*' => Http::response($body, $status)]);
        $provider = Provider::factory()->cloud($driver)->create(['name' => 'Penyedia', 'url' => 'https://ai.example/v1']);
        $model = ProviderModel::factory()->for($provider)->create(['model' => 'model-x']);

        $events = $this->events($this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Halo']));

        $this->assertStringContainsString($expected, end($events)['message']);
    }

    public static function kesalahanPenyedia(): array
    {
        return [
            'API key salah' => [ProviderDriver::Anthropic, 401, ['error' => ['message' => 'invalid x-api-key']], 'API key untuk Penyedia ditolak'],
            'API key Gemini salah' => [ProviderDriver::Gemini, 400, ['error' => ['message' => 'API key not valid. Please pass a valid API key.', 'status' => 'INVALID_ARGUMENT']], 'API key untuk Penyedia ditolak'],
            'API key Gemini yang baru dibuat' => [ProviderDriver::Gemini, 401, [['error' => ['message' => 'Request had invalid authentication credentials.', 'status' => 'UNAUTHENTICATED']]], 'butuh sekitar satu menit untuk aktif'],
            'API key Gemini bocor' => [ProviderDriver::Gemini, 403, [['error' => ['message' => 'Your API key was reported as leaked.']]], 'API key untuk Penyedia ditolak'],
            'kuota habis' => [ProviderDriver::OpenAi, 429, ['error' => ['code' => 'insufficient_quota', 'message' => 'quota']], 'Kredit atau batas biaya Penyedia habis'],
            'kredit Claude habis' => [ProviderDriver::Anthropic, 400, ['error' => ['type' => 'invalid_request_error', 'message' => 'Your credit balance is too low to access the Anthropic API. Please go to Plans & Billing to upgrade or purchase credits.']], 'Kredit atau batas biaya Penyedia habis'],
            'kredit Gemini habis' => [ProviderDriver::Gemini, 402, [['error' => ['message' => 'Prepay credits depleted.']]], 'Kredit atau batas biaya Penyedia habis'],
            'terlalu banyak permintaan' => [ProviderDriver::Gemini, 429, [['error' => ['message' => 'Resource has been exhausted.', 'status' => 'RESOURCE_EXHAUSTED']]], 'Terlalu banyak permintaan ke Penyedia'],
            'proyek ditolak' => [ProviderDriver::Gemini, 403, [['error' => ['message' => 'Your project has been denied access.', 'status' => 'PERMISSION_DENIED']]], 'Penyedia menolak akun atau proyek ini'],
            'model tidak ada' => [ProviderDriver::OpenAiCompatible, 404, ['error' => ['message' => 'model not found']], 'Model model-x tidak tersedia di Penyedia'],
            'obrolan terlalu panjang' => [ProviderDriver::OpenAiCompatible, 400, ['error' => ['message' => 'This model has a maximum context length of 4096 tokens']], 'terlalu panjang untuk model model-x'],
            'model tanpa alat' => [ProviderDriver::OpenAiCompatible, 404, ['error' => ['message' => 'No endpoints found that support tool use.']], 'Model model-x tidak bisa memakai alat'],
            'server Claude sibuk' => [ProviderDriver::Anthropic, 529, ['error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']], 'Server Penyedia sedang sibuk'],
            'server sibuk' => [ProviderDriver::OpenAiCompatible, 503, ['error' => ['message' => 'overloaded']], 'Server Penyedia sedang sibuk'],
            'lainnya' => [ProviderDriver::OpenAiCompatible, 500, ['error' => ['message' => 'boom']], 'Terjadi kesalahan saat menghubungi Penyedia'],
        ];
    }
}
