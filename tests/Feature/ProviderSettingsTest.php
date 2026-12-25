<?php

namespace Tests\Feature;

use App\Ai\ChatAgent;
use App\Ai\ProviderDriver;
use App\Models\Provider;
use App\Models\ProviderModel;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia;
use Laravel\Ai\Models\ConversationMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class ProviderSettingsTest extends TestCase
{
    use RunsTurns;

    public function test_api_key_disimpan_terenkripsi_dan_tidak_dikirim_ke_browser(): void
    {
        $this->post('/settings/providers', [
            'name' => 'Claude', 'driver' => 'anthropic', 'api_key' => 'sk-ant-rahasia',
        ])->assertSessionHasNoErrors();

        $this->assertStringNotContainsString('sk-ant-rahasia', DB::table('providers')->value('api_key'));
        $this->assertSame('sk-ant-rahasia', Provider::query()->sole()->api_key);

        $this->get('/settings')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Settings', false)
                ->where('providers.0.has_api_key', true)
                ->missing('providers.0.api_key'))
            ->assertDontSee('sk-ant-rahasia');
    }

    public function test_openai_compatible_wajib_punya_alamat_tetapi_tidak_wajib_api_key(): void
    {
        $this->post('/settings/providers', ['name' => 'LM Studio', 'driver' => 'openai-compatible'])
            ->assertSessionHasErrors('url')
            ->assertSessionDoesntHaveErrors('api_key');
    }

    public function test_provider_online_wajib_punya_api_key(): void
    {
        $this->post('/settings/providers', ['name' => 'Gemini', 'driver' => 'gemini'])->assertSessionHasErrors('api_key');
    }

    public function test_mengosongkan_api_key_saat_mengubah_tidak_menghapusnya(): void
    {
        $provider = Provider::factory()->cloud(ProviderDriver::Gemini, 'kunci-lama')->create();

        $this->patch("/settings/providers/{$provider->id}", ['name' => 'Gemini Pribadi', 'driver' => 'gemini', 'api_key' => ''])
            ->assertSessionHasNoErrors();

        $this->assertSame('Gemini Pribadi', $provider->refresh()->name);
        $this->assertSame('kunci-lama', $provider->api_key);
    }

    public function test_ambil_daftar_model_menambah_yang_baru_dan_menjaga_pengaturan_lama(): void
    {
        $provider = Provider::factory()->create();
        ProviderModel::factory()->for($provider)->vision()->create(['model' => 'qwen-vl', 'label' => 'Qwen']);
        Http::fake(['localhost:1234/v1/models' => Http::response(['data' => [
            ['id' => 'qwen-vl'], ['id' => 'llama-3'], ['id' => 'text-embedding-nomic'],
        ]])]);

        $this->post("/settings/providers/{$provider->id}/fetch-models")->assertSessionHas('notice', '2 model baru ditambahkan.');

        $this->assertDatabaseHas('provider_models', ['model' => 'qwen-vl', 'label' => 'Qwen', 'supports_images' => true, 'is_default' => true]);
        $this->assertDatabaseHas('provider_models', ['model' => 'llama-3', 'is_enabled' => true, 'is_default' => false]);
        $this->assertDatabaseHas('provider_models', ['model' => 'text-embedding-nomic', 'is_enabled' => false]);
    }

    public function test_daftar_model_yang_panjang_disimpan_sekaligus(): void
    {
        $provider = Provider::factory()->create();
        Http::fake(['localhost:1234/v1/models' => Http::response([
            'data' => array_map(fn (int $number): array => ['id' => "penyedia/model-{$number}"], range(500, 1)),
        ])]);
        DB::enableQueryLog();

        $this->post("/settings/providers/{$provider->id}/fetch-models")->assertSessionHas('notice', '500 model baru ditambahkan.');

        // Menyimpan satu per satu pernah membuat daftar OpenRouter (489 model) melewati batas 30 detik PHP.
        $this->assertLessThan(20, count(DB::getQueryLog()));
        $this->assertDatabaseCount('provider_models', 500);
        $this->assertDatabaseHas('provider_models', ['model' => 'penyedia/model-500', 'is_default' => true]);
    }

    public function test_model_yang_dilaporkan_bisa_membaca_gambar_langsung_ditandai(): void
    {
        $provider = Provider::factory()->create(['url' => 'https://openrouter.ai/api/v1']);
        ProviderModel::factory()->for($provider)->create(['model' => 'lama/gambar']);
        ProviderModel::factory()->for($provider)->vision()->create(['model' => 'lama/dicentang-sendiri']);
        $modelProviderLain = ProviderModel::factory()->create(['model' => 'lama/gambar']);
        Http::fake(['openrouter.ai/api/v1/models' => Http::response(['data' => [
            ['id' => 'lama/gambar', 'architecture' => ['input_modalities' => ['text', 'image']]],
            ['id' => 'lama/dicentang-sendiri', 'architecture' => ['input_modalities' => ['text']]],
            ['id' => 'baru/gambar', 'architecture' => ['input_modalities' => ['image', 'text']]],
            ['id' => 'baru/teks', 'architecture' => ['input_modalities' => ['text']]],
        ]])]);

        $this->post("/settings/providers/{$provider->id}/fetch-models")
            ->assertSessionHas('notice', '2 model baru ditambahkan. 1 model lama ditandai bisa membaca gambar.');

        $this->assertSame(
            ['baru/gambar' => true, 'baru/teks' => false, 'lama/dicentang-sendiri' => true, 'lama/gambar' => true],
            $provider->models()->pluck('supports_images', 'model')->all(),
        );
        $this->assertFalse($modelProviderLain->refresh()->supports_images);
    }

    public function test_dukungan_alat_diisi_dari_laporan_tanpa_menimpa_pilihan_pengguna(): void
    {
        $provider = Provider::factory()->create(['url' => 'https://openrouter.ai/api/v1']);
        ProviderModel::factory()->for($provider)->create(['model' => 'lama/belum-diketahui']);
        ProviderModel::factory()->for($provider)->create(['model' => 'lama/dimatikan-sendiri', 'supports_tools' => false]);
        ProviderModel::factory()->for($provider)->create(['model' => 'lama/tidak-dilaporkan']);
        Http::fake(['openrouter.ai/api/v1/models' => Http::response(['data' => [
            ['id' => 'lama/belum-diketahui', 'supported_parameters' => ['temperature']],
            ['id' => 'lama/dimatikan-sendiri', 'supported_parameters' => ['tools']],
            ['id' => 'lama/tidak-dilaporkan'],
            ['id' => 'baru/dengan-alat', 'supported_parameters' => ['tools', 'temperature']],
            ['id' => 'baru/tanpa-alat', 'supported_parameters' => []],
        ]])]);

        $this->post("/settings/providers/{$provider->id}/fetch-models")->assertSessionHas('notice', '2 model baru ditambahkan.');

        $this->assertSame([
            'baru/dengan-alat' => true,
            'baru/tanpa-alat' => false,
            'lama/belum-diketahui' => false,
            'lama/dimatikan-sendiri' => false,
            'lama/tidak-dilaporkan' => null,
        ], $provider->models()->pluck('supports_tools', 'model')->all());
        $this->get('/settings')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('providers.0.models.4.model', 'lama/tidak-dilaporkan')
            ->where('providers.0.models.4.supports_tools', true));
    }

    #[DataProvider('alamatProvider')]
    public function test_provider_di_pc_ini_dikenali_dari_alamatnya(string $url, bool $isLocal): void
    {
        $this->post('/settings/providers', ['name' => 'Server', 'driver' => 'openai-compatible', 'url' => $url])->assertSessionHasNoErrors();

        $this->assertSame($isLocal, Provider::query()->sole()->is_local);
    }

    public static function alamatProvider(): array
    {
        return [
            'localhost' => ['http://localhost:9887/v1', true],
            'IPv4 loopback' => ['http://127.0.0.1:1234/v1', true],
            'IPv6 loopback' => ['http://[::1]:1234/v1', true],
            'PC lain di jaringan' => ['http://192.168.1.10:1234/v1', false],
            'online' => ['https://openrouter.ai/api/v1', false],
            'nama yang menyerupai' => ['https://localhost.example.com/v1', false],
        ];
    }

    public function test_pilihan_pengguna_tentang_provider_lokal_dihormati(): void
    {
        $provider = Provider::factory()->create(['url' => 'http://192.168.1.10:1234/v1']);

        $this->patch("/settings/providers/{$provider->id}", [
            'name' => 'Server rumah', 'driver' => 'openai-compatible', 'url' => $provider->url, 'is_local' => true,
        ])->assertSessionHasNoErrors();

        $this->assertTrue($provider->refresh()->is_local);
        $this->get('/settings')->assertInertia(fn (AssertableInertia $page) => $page->where('providers.0.is_local', true));
    }

    public function test_daftar_model_claude_dan_gemini(): void
    {
        $claude = Provider::factory()->cloud(ProviderDriver::Anthropic, 'kunci-claude')->create();
        $gemini = Provider::factory()->cloud(ProviderDriver::Gemini, 'kunci-gemini')->create();
        Http::fake([
            'api.anthropic.com/*' => Http::response(['data' => [['id' => 'claude-opus-5-6']]]),
            'generativelanguage.googleapis.com/*' => Http::response(['models' => [
                ['name' => 'models/gemini-pro', 'supportedGenerationMethods' => ['generateContent']],
                ['name' => 'models/khusus-embed', 'supportedGenerationMethods' => ['embedContent']],
            ]]),
        ]);

        $this->post("/settings/providers/{$claude->id}/fetch-models");
        $this->post("/settings/providers/{$gemini->id}/fetch-models");

        $this->assertSame(['claude-opus-5-6', 'gemini-pro'], ProviderModel::query()->orderBy('model')->pluck('model')->all());
        Http::assertSent(fn ($request) => $request->hasHeader('x-api-key', 'kunci-claude') && $request->hasHeader('anthropic-version'));
        Http::assertSent(fn ($request) => $request->hasHeader('x-goog-api-key', 'kunci-gemini'));
    }

    public function test_tes_koneksi_menjelaskan_server_yang_mati(): void
    {
        $provider = Provider::factory()->create();
        Http::fake(['localhost:1234/*' => Http::failedConnection()]);

        $this->post("/settings/providers/{$provider->id}/test")->assertSessionHas(
            'problem',
            'Tidak bisa terhubung ke LM Studio di http://localhost:1234/v1. Pastikan servernya sudah menyala.',
        );
    }

    public function test_tes_koneksi_provider_lokal_tidak_mengirim_pesan(): void
    {
        $provider = ProviderModel::factory()->create()->provider;
        Http::fake(['localhost:1234/v1/models' => Http::response(['data' => [['id' => 'qwen']]])]);

        $this->post("/settings/providers/{$provider->id}/test")->assertSessionHas('notice', 'Terhubung ke LM Studio. 1 model ditemukan.');

        Http::assertSentCount(1);
    }

    public function test_tes_koneksi_provider_online_mencoba_satu_model_tanpa_data_pengguna(): void
    {
        $provider = $this->claude(['claude-a', 'claude-b']);
        $this->fakeClaude();

        $this->post("/settings/providers/{$provider->id}/test")
            ->assertSessionHas('notice', 'Terhubung ke Claude. 2 model ditemukan, dan claude-a menjawab.');

        $request = $this->sent()->last();
        $this->assertSame('claude-a', $request['model']);
        $this->assertCount(1, $request['messages']);
        $this->assertArrayNotHasKey('tools', $request->data());
        $this->assertDatabaseEmpty('agent_conversations');
    }

    public function test_tes_koneksi_memakai_model_bawaan_lalu_model_yang_terakhir_menjawab(): void
    {
        $provider = $this->claude(['claude-a', 'claude-b', 'claude-c']);
        $this->fakeClaude();
        ConversationMessage::query()->create([
            'id' => (string) str()->uuid7(), 'conversation_id' => $this->pendingTurn()->conversationId, 'agent' => ChatAgent::class, 'role' => 'assistant', 'content' => 'Halo',
            'attachments' => [], 'steps' => [], 'usage' => [], 'meta' => ['provider' => $provider->sdkName(), 'model' => 'claude-c'], 'status' => 'completed',
        ]);

        $this->post("/settings/providers/{$provider->id}/test");
        $this->assertSame('claude-c', $this->sent()->last()['model']);

        $provider->models()->where('model', 'claude-b')->sole()->makeDefault();
        $this->post("/settings/providers/{$provider->id}/test");
        $this->assertSame('claude-b', $this->sent()->last()['model']);
    }

    public function test_tes_koneksi_gagal_kalau_kredit_habis_walaupun_daftar_model_berhasil(): void
    {
        $provider = $this->claude(['claude-a']);
        $this->fakeClaude(Http::response(['error' => ['message' => 'Your credit balance is too low to access the Anthropic API.']], 400));

        $this->post("/settings/providers/{$provider->id}/test")
            ->assertSessionHas('problem', 'Kredit atau batas biaya Claude habis. Isi lagi, tunggu kredit berikutnya, atau ganti model.')
            ->assertSessionHas('problem_url', 'https://platform.claude.com/spending/billing')
            ->assertSessionMissing('notice');
    }

    public function test_tes_koneksi_tanpa_model_aktif_mengaku_belum_memeriksa_kredit(): void
    {
        $provider = $this->claude([]);
        $this->fakeClaude();

        $this->post("/settings/providers/{$provider->id}/test")->assertSessionHas(
            'notice',
            'Terhubung ke Claude. 2 model ditemukan. Kreditnya belum diperiksa karena belum ada model yang aktif di sini. Ambil daftar modelnya dulu.',
        );
    }

    /**
     * @param  list<string>  $models
     */
    private function claude(array $models): Provider
    {
        $provider = Provider::factory()->cloud(ProviderDriver::Anthropic)->create(['name' => 'Claude']);

        foreach ($models as $model) {
            ProviderModel::factory()->for($provider)->create(['model' => $model]);
        }

        return $provider;
    }

    private function fakeClaude(?PromiseInterface $answer = null): void
    {
        Http::fake([
            'api.anthropic.com/v1/models*' => Http::response(['data' => [['id' => 'claude-a'], ['id' => 'claude-b']]]),
            'api.anthropic.com/v1/messages' => $answer ?? Http::response([
                'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-a', 'stop_reason' => 'end_turn',
                'content' => [['type' => 'text', 'text' => 'Siap']], 'usage' => ['input_tokens' => 5, 'output_tokens' => 2],
            ]),
        ]);
    }

    public function test_api_key_tidak_ditulis_ke_log(): void
    {
        $provider = Provider::factory()->cloud(ProviderDriver::OpenAi, 'sk-sangat-rahasia')->create();
        Http::fake(['api.openai.com/*' => Http::response(['error' => ['message' => 'Incorrect API key: sk-sangat-rahasia']], 401)]);
        Log::shouldReceive('error')->once()->withArgs(
            fn (string $message, array $context) => str_contains($context['detail'], '[API key]')
                && ! str_contains(json_encode($context), 'sk-sangat-rahasia')
        );

        $this->post("/settings/providers/{$provider->id}/test")
            ->assertSessionHas('problem', 'API key untuk OpenAI ditolak. Pastikan key-nya disalin utuh dan masih aktif.');
    }

    public function test_hanya_satu_model_bawaan(): void
    {
        $lama = ProviderModel::factory()->create(['is_default' => true]);
        $baru = ProviderModel::factory()->create(['is_enabled' => false]);

        $this->patch("/settings/models/{$baru->id}", ['is_default' => true])->assertSessionHasNoErrors();

        $this->assertFalse($lama->refresh()->is_default);
        $this->assertTrue($baru->refresh()->is_default);
        $this->assertTrue($baru->is_enabled);
    }

    public function test_menghapus_provider_ikut_menghapus_modelnya(): void
    {
        $model = ProviderModel::factory()->create();

        $this->delete("/settings/providers/{$model->provider_id}");

        $this->assertDatabaseEmpty('providers');
        $this->assertDatabaseEmpty('provider_models');
    }
}
