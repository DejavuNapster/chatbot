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

    /**
     * @param  array<string, mixed>  $body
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
            'kuota habis' => [ProviderDriver::OpenAi, 429, ['error' => ['code' => 'insufficient_quota', 'message' => 'quota']], 'Batas pemakaian Penyedia sudah tercapai'],
            'model tidak ada' => [ProviderDriver::OpenAiCompatible, 404, ['error' => ['message' => 'model not found']], 'Model model-x tidak tersedia di Penyedia'],
            'obrolan terlalu panjang' => [ProviderDriver::OpenAiCompatible, 400, ['error' => ['message' => 'This model has a maximum context length of 4096 tokens']], 'terlalu panjang untuk model model-x'],
            'model tanpa alat' => [ProviderDriver::OpenAiCompatible, 404, ['error' => ['message' => 'No endpoints found that support tool use.']], 'Model model-x tidak bisa memakai alat'],
            'server sibuk' => [ProviderDriver::OpenAiCompatible, 503, ['error' => ['message' => 'overloaded']], 'Server Penyedia sedang sibuk'],
            'lainnya' => [ProviderDriver::OpenAiCompatible, 500, ['error' => ['message' => 'boom']], 'Terjadi kesalahan saat menghubungi Penyedia'],
        ];
    }
}
