<?php

namespace Tests\Feature;

use App\Ai\ProviderDriver;
use App\Models\Provider;
use App\Models\ProviderModel;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesClaude;
use Tests\TestCase;

class ClaudeConnectionTest extends TestCase
{
    use FakesClaude;

    private const SIGNED_OUT = ['loggedIn' => false, 'authMethod' => 'none'];

    /**
     * @param  array<string, mixed>  $status
     * @param  array<string, mixed>  $expected
     */
    #[DataProvider('statuses')]
    public function test_status_login_dilaporkan_tanpa_data_akun(array $status, array $expected): void
    {
        $this->fakeClaude(['status' => $status]);

        $this->getJson('/settings/accounts/claude-subscription')->assertOk()->assertExactJson(['installed' => true, ...$expected]);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function statuses(): array
    {
        return [
            'langganan' => [['loggedIn' => true, 'authMethod' => 'claude.ai', 'subscriptionType' => 'pro', 'email' => 'orang@contoh.test'], ['signed_in' => true, 'other_account' => false, 'plan' => 'pro']],
            'belum login' => [self::SIGNED_OUT, ['signed_in' => false, 'other_account' => false, 'plan' => null]],
            'akun API' => [['loggedIn' => true, 'authMethod' => 'console'], ['signed_in' => false, 'other_account' => true, 'plan' => null]],
        ];
    }

    public function test_program_yang_belum_terpasang_dilaporkan(): void
    {
        config(['chat.claude.command' => []]);

        $this->getJson('/settings/accounts/claude-subscription')->assertOk()->assertExactJson(['installed' => false, 'signed_in' => false, 'other_account' => false, 'plan' => null]);
        $this->postJson('/settings/accounts/claude-subscription/sign-in')->assertUnprocessable()->assertJsonPath('message', 'Claude Code tidak ditemukan di PC ini. Hubungkan lagi lewat halaman Model.');
    }

    public function test_login_dijalankan_oleh_claude_code(): void
    {
        $this->fakeClaude(['status' => self::SIGNED_OUT, 'statusSesudahLogin' => ['loggedIn' => true, 'authMethod' => 'claude.ai', 'subscriptionType' => 'pro']]);

        $this->postJson('/settings/accounts/claude-subscription/sign-in')->assertOk()->assertJson(['signed_in' => true, 'plan' => 'pro']);

        $this->assertContains('auth login --claudeai', $this->claudeReceived('perintah'));
    }

    public function test_login_yang_tidak_diselesaikan_dijelaskan(): void
    {
        $this->fakeClaude(['status' => self::SIGNED_OUT, 'statusSesudahLogin' => self::SIGNED_OUT]);

        $this->postJson('/settings/accounts/claude-subscription/sign-in')->assertUnprocessable()
            ->assertJsonPath('message', 'Login belum selesai. Coba lagi, atau jalankan “claude auth login” di PowerShell lalu klik Periksa lagi.');
    }

    public function test_penyedia_tanpa_akun_tidak_punya_alamat_login(): void
    {
        $this->getJson('/settings/accounts/openai')->assertNotFound();
        $this->getJson('/settings/accounts/tidak-ada')->assertNotFound();
    }

    public function test_langganan_disimpan_sebagai_penyedia_online_tanpa_key(): void
    {
        $lokal = ProviderModel::factory()->create(['is_default' => true]);
        $this->fakeClaude();

        $response = $this->postJson('/settings/connections', ['driver' => 'claude-subscription', 'api_key' => 'diabaikan'])->assertCreated();

        $this->assertSame(['claude-a', 'claude-b'], array_column($response->json('models'), 'model'));
        $provider = Provider::query()->where('driver', 'claude-subscription')->sole();
        $this->assertSame(['Claude (langganan)', null, null, false], [$provider->name, $provider->api_key, $provider->url, $provider->is_local]);
        $this->assertSame([[true, true], [true, true]], $provider->models->map(fn (ProviderModel $model): array => [$model->supports_images, $model->supports_tools])->all());
        $this->assertTrue($lokal->refresh()->is_default);
        // Tidak ada pertanyaan yang dikirim, jadi kuotanya tidak terpakai.
        $this->assertCount(0, $this->claudeReceived('pesan'));
        $this->assertClaudeCleanedUp();
        Http::assertNothingSent();
    }

    public function test_model_terbaru_ikut_diambil(): void
    {
        $this->fakeClaude(['modelBaru' => [['value' => 'claude-c', 'resolvedModel' => 'claude-c']]]);
        $provider = $this->claudeModel()->provider;

        $this->post("/settings/providers/{$provider->id}/fetch-models")->assertSessionHas('notice', '2 model baru ditambahkan.');

        $this->assertSame(['claude-a', 'claude-b', 'claude-c'], $provider->models()->orderBy('model')->pluck('model')->all());
        $this->assertContains('DISABLE_AUTOUPDATER', $this->claudeReceived('lingkungan')->sole());
    }

    public function test_langganan_bisa_berdampingan_dengan_api_key_tetapi_hanya_satu(): void
    {
        Provider::factory()->cloud(ProviderDriver::Anthropic)->create();
        $this->fakeClaude();

        $this->postJson('/settings/connections', ['driver' => 'claude-subscription'])->assertCreated();

        $this->postJson('/settings/connections', ['driver' => 'claude-subscription'])->assertUnprocessable()->assertJsonPath('message', 'Claude (langganan) sudah ada di halaman Model.');
    }

    public function test_tanpa_login_tidak_ada_yang_disimpan(): void
    {
        $this->fakeClaude(['akun' => ['tokenSource' => 'none']]);

        $this->postJson('/settings/connections', ['driver' => 'claude-subscription'])->assertUnprocessable()
            ->assertJsonPath('message', 'Claude Code tidak sedang login dengan langganan Claude. Login lagi lewat halaman Model.');

        $this->assertDatabaseEmpty('providers');
        $this->assertClaudeCleanedUp();
    }

    public function test_mencoba_model_mengirim_satu_pertanyaan_tanpa_alat(): void
    {
        $this->fakeClaude(['giliran' => [['Siap']]]);
        $model = $this->claudeModel();

        $this->postJson("/settings/models/{$model->id}/try", ['make_default' => true])->assertOk()->assertExactJson(['name' => 'claude-a']);

        $this->assertSame(['Balas dengan satu kata: siap'], $this->claudeQuestions());
        $this->assertNotContains('--allowedTools', $this->claudeReceived('argumen')->sole());
        $this->assertTrue($model->refresh()->is_default);
        $this->assertDatabaseEmpty('agent_conversations');
    }

    public function test_penyedia_langganan_tidak_bisa_dibuat_manual_atau_dijadikan_lokal(): void
    {
        $this->post('/settings/providers', ['name' => 'Claude', 'driver' => 'claude-subscription'])->assertSessionHasErrors('driver');
        $lokal = Provider::factory()->create();
        $this->patch("/settings/providers/{$lokal->id}", ['name' => 'Claude', 'driver' => 'claude-subscription', 'url' => 'http://localhost'])->assertSessionHasErrors('driver');
        $provider = $this->claudeModel()->provider;

        $this->patch("/settings/providers/{$provider->id}", ['name' => 'Claude saya', 'is_active' => false, 'is_local' => true, 'driver' => 'openai', 'url' => 'http://localhost', 'api_key' => 'kunci'])
            ->assertSessionHasNoErrors();

        $provider->refresh();
        $this->assertSame(['Claude saya', false, false, ProviderDriver::ClaudeSubscription, null, null], [
            $provider->name, $provider->is_active, $provider->is_local, $provider->driver, $provider->url, $provider->api_key,
        ]);
        $this->get('/settings')->assertInertia(fn (Assert $page) => $page
            ->where('drivers', fn ($drivers): bool => $drivers->where('uses_account', true)->pluck('value')->all() === ['claude-subscription', 'gemini-subscription']));
    }
}
