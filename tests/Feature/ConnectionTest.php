<?php

namespace Tests\Feature;

use App\Ai\ProviderDriver;
use App\Models\Provider;
use App\Models\ProviderModel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ConnectionTest extends TestCase
{
    public function test_key_yang_benar_menyimpan_penyedia_online_beserta_modelnya(): void
    {
        $lokal = ProviderModel::factory()->create(['is_default' => true]);
        $this->fakeGeminiModels();

        $response = $this->postJson('/settings/connections', ['driver' => 'gemini', 'api_key' => ' kunci-gemini '])->assertCreated();

        $provider = Provider::query()->where('driver', 'gemini')->sole();
        $this->assertSame(['Gemini', 'kunci-gemini', null, false, true], [$provider->name, $provider->api_key, $provider->url, $provider->is_local, $provider->is_active]);
        $this->assertStringNotContainsString('kunci-gemini', DB::table('providers')->where('id', $provider->id)->value('api_key'));
        $this->assertSame(['gemini-baru', 'gemini-lama'], array_column($response->json('models'), 'model'));
        $this->assertStringNotContainsString('kunci-gemini', $response->content());
        $this->assertDatabaseHas('provider_models', ['provider_id' => $provider->id, 'model' => 'gemini-suara-tts', 'is_enabled' => false]);
        $this->assertTrue($lokal->refresh()->is_default);
        Http::assertSentCount(1);
    }

    public function test_menyambungkan_tidak_memindahkan_obrolan_baru_dari_model_yang_sudah_ada(): void
    {
        // Tidak ada yang ditandai bawaan, misalnya setelah provider bawaannya dihapus.
        $lokal = ProviderModel::factory()->create(['is_default' => false]);
        $this->fakeGeminiModels();

        $this->postJson('/settings/connections', ['driver' => 'gemini', 'api_key' => 'kunci-gemini'])->assertCreated();

        $this->assertTrue(ProviderModel::default()->is($lokal));
    }

    public function test_key_yang_ditolak_tidak_menyimpan_apa_pun_dan_tidak_masuk_log(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'invalid x-api-key: sk-ant-salah']], 401)]);
        Log::shouldReceive('error')->once()->withArgs(
            fn (string $message, array $context): bool => ! str_contains(json_encode($context), 'sk-ant-salah')
        );

        $this->postJson('/settings/connections', ['driver' => 'anthropic', 'api_key' => 'sk-ant-salah'])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'API key untuk Claude ditolak. Pastikan key-nya disalin utuh dan masih aktif.', 'help_url' => null]);

        $this->assertDatabaseEmpty('providers');
    }

    public function test_akun_yang_ditolak_mendapat_tautan_ke_halaman_tagihan(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Your project has been denied access.']], 403)]);

        $this->postJson('/settings/connections', ['driver' => 'gemini', 'api_key' => 'kunci'])
            ->assertUnprocessable()
            ->assertJson(['help_url' => 'https://aistudio.google.com/billing']);
    }

    public function test_key_tanpa_model_obrolan_tidak_disimpan(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['models' => []])]);

        $this->postJson('/settings/connections', ['driver' => 'gemini', 'api_key' => 'kunci'])
            ->assertUnprocessable()
            ->assertJson(['message' => 'Key-nya diterima, tetapi Gemini tidak memberikan model obrolan untuk akun ini.']);

        $this->assertDatabaseEmpty('providers');
    }

    public function test_penyedia_yang_sudah_ada_tidak_dibuat_dua_kali(): void
    {
        Provider::factory()->cloud(ProviderDriver::Anthropic, 'kunci-lama')->create();

        $this->postJson('/settings/connections', ['driver' => 'anthropic', 'api_key' => 'kunci-baru'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Claude sudah ada di halaman Model. Ganti key-nya lewat tombol Ubah.');

        $this->assertSame('kunci-lama', Provider::query()->sole()->api_key);
        Http::assertNothingSent();
    }

    public function test_isian_yang_tidak_sah_ditolak_tanpa_menghubungi_penyedia(): void
    {
        $this->postJson('/settings/connections', ['driver' => 'openai', 'api_key' => 'kunci'])->assertJsonValidationErrors('driver');
        $this->postJson('/settings/connections', ['driver' => 'gemini'])->assertJsonPath('message', 'Tempel API key-nya dulu.');
        $this->postJson('/settings/connections', ['driver' => 'gemini', 'api_key' => "kunci\r\nX-Lain: 1"])
            ->assertJsonPath('message', 'API key tidak boleh berisi spasi atau baris baru.');

        Http::assertNothingSent();
    }

    public function test_mencoba_model_mengirim_pesan_tanpa_menyimpannya_di_google(): void
    {
        $lama = ProviderModel::factory()->create(['is_default' => true]);
        $model = $this->geminiModel();
        $this->fakeGeminiAnswer();

        $this->postJson("/settings/models/{$model->id}/try")->assertOk()->assertExactJson(['name' => 'gemini-baru']);

        Http::assertSent(fn (Request $request): bool => $request['store'] === false && $request['model'] === 'gemini-baru' && ! isset($request['tools']));
        $this->assertTrue($lama->refresh()->is_default);
        $this->assertDatabaseEmpty('agent_conversations');
    }

    public function test_model_yang_berhasil_bisa_dijadikan_bawaan(): void
    {
        $lama = ProviderModel::factory()->create(['is_default' => true]);
        $model = $this->geminiModel();
        $this->fakeGeminiAnswer();

        $this->postJson("/settings/models/{$model->id}/try", ['make_default' => true])->assertOk();

        $this->assertTrue($model->refresh()->is_default);
        $this->assertFalse($lama->refresh()->is_default);
    }

    public function test_model_yang_gagal_dijelaskan_dan_tidak_dijadikan_bawaan(): void
    {
        $lama = ProviderModel::factory()->create(['is_default' => true]);
        $model = $this->geminiModel();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([['error' => ['message' => 'Prepay credits depleted.']]], 402)]);

        $this->postJson("/settings/models/{$model->id}/try", ['make_default' => true])
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Kredit atau batas biaya Gemini habis. Isi lagi, tunggu kredit berikutnya, atau ganti model.',
                'help_url' => 'https://aistudio.google.com/billing',
            ]);

        $this->assertTrue($lama->refresh()->is_default);
    }

    private function geminiModel(): ProviderModel
    {
        return ProviderModel::factory()
            ->for(Provider::factory()->cloud(ProviderDriver::Gemini)->state(['name' => 'Gemini']))
            ->create(['model' => 'gemini-baru']);
    }

    private function fakeGeminiModels(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['models' => array_map(
            fn (string $name): array => ['name' => "models/{$name}", 'supportedGenerationMethods' => ['generateContent']],
            ['gemini-baru', 'gemini-suara-tts', 'gemini-lama'],
        )])]);
    }

    private function fakeGeminiAnswer(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'id' => 'int_1', 'model' => 'gemini-baru', 'status' => 'completed',
            'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'Siap']]]],
        ])]);
    }
}
