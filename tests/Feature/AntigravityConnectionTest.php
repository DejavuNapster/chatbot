<?php

namespace Tests\Feature;

use App\Ai\ProviderDriver;
use App\Antigravity\AntigravityProgram;
use App\Models\Provider;
use App\Models\ProviderModel;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesAntigravity;
use Tests\TestCase;

class AntigravityConnectionTest extends TestCase
{
    use FakesAntigravity;

    private const SIGNED_IN = 'Signed in as orang@contoh.test (Google OAuth).';

    /**
     * @param  array<string, mixed>  $expected
     */
    #[DataProvider('statuses')]
    public function test_status_login_dilaporkan_tanpa_data_akun(?string $status, array $expected): void
    {
        $this->fakeAntigravity(['status' => $status]);

        $this->getJson('/settings/accounts/gemini-subscription')->assertOk()->assertExactJson(['installed' => true, 'plan' => null, ...$expected]);
    }

    /**
     * @return array<string, array{?string, array<string, mixed>}>
     */
    public static function statuses(): array
    {
        return [
            'akun Google' => [self::SIGNED_IN, ['signed_in' => true, 'other_account' => false]],
            'belum login' => [null, ['signed_in' => false, 'other_account' => false]],
            'API key' => ['Signed in with an API key.', ['signed_in' => false, 'other_account' => true]],
        ];
    }

    public function test_program_yang_belum_terpasang_dilaporkan(): void
    {
        config(['chat.antigravity.command' => []]);

        $this->getJson('/settings/accounts/gemini-subscription')->assertOk()->assertExactJson(['installed' => false, 'signed_in' => false, 'other_account' => false, 'plan' => null]);
    }

    public function test_login_dijalankan_oleh_antigravity(): void
    {
        $this->fakeAntigravity(['status' => null, 'statusSesudahLogin' => self::SIGNED_IN]);

        $this->postJson('/settings/accounts/gemini-subscription/sign-in')->assertOk()->assertJson(['signed_in' => true]);

        $this->assertContains('login', $this->antigravityReceived('perintah'));
    }

    public function test_login_yang_tidak_diselesaikan_dijelaskan(): void
    {
        $this->fakeAntigravity(['status' => null, 'statusSesudahLogin' => null]);

        $this->postJson('/settings/accounts/gemini-subscription/sign-in')->assertUnprocessable()
            ->assertJsonPath('message', 'Login belum selesai. Coba lagi, atau jalankan “agy login” di PowerShell lalu klik Periksa lagi.');
    }

    public function test_sisa_kuota_yang_paling_sedikit_dilaporkan(): void
    {
        $this->fakeAntigravity(['kuota' => [[0.9, '2026-12-27T09:00:00Z'], [0.25, '2027-01-01T09:00:00Z']]]);

        $this->getJson('/settings/accounts/gemini-subscription/usage')->assertOk()
            ->assertExactJson(['usage' => [['period' => null, 'remaining' => 0.25, 'resets_at' => strtotime('2027-01-01T09:00:00Z')]]]);
    }

    public function test_kuota_tidak_diperiksa_selagi_ada_jawaban_yang_berjalan(): void
    {
        $this->fakeAntigravity();
        $program = app(AntigravityProgram::class);
        $process = $program->open('');

        $this->assertNull($program->usage());
        $process->stop();

        $this->assertNotNull($program->usage());
        $this->assertCount(1, $this->antigravityReceived('perintah')->filter(fn (string $command): bool => $command === 'usage --json'));
    }

    public function test_langganan_disimpan_sebagai_penyedia_online_tanpa_key(): void
    {
        Provider::factory()->cloud(ProviderDriver::Gemini)->create();
        $this->fakeAntigravity();

        $response = $this->postJson('/settings/connections', ['driver' => 'gemini-subscription', 'api_key' => 'diabaikan'])->assertCreated();

        $this->assertSame(['gemini-a-high', 'gemini-a-low'], array_column($response->json('models'), 'model'));
        $provider = Provider::query()->where('driver', 'gemini-subscription')->sole();
        $this->assertSame(['Gemini (langganan)', null, null, false], [$provider->name, $provider->api_key, $provider->url, $provider->is_local]);
        $this->assertSame([[true, true], [true, true]], $provider->models->map(fn (ProviderModel $model): array => [$model->supports_images, $model->supports_tools])->all());
        // Tidak ada pertanyaan yang dikirim, jadi kuotanya tidak terpakai.
        $this->assertCount(0, $this->antigravityReceived('pesan'));
        $this->assertAntigravityCleanedUp();
        Http::assertNothingSent();
    }

    public function test_tanpa_login_tidak_ada_yang_disimpan(): void
    {
        $this->fakeAntigravity(['status' => null]);

        $this->postJson('/settings/connections', ['driver' => 'gemini-subscription'])->assertUnprocessable()
            ->assertJsonPath('message', 'Antigravity tidak sedang login dengan akun Google. Login lagi lewat halaman Model.');

        $this->assertDatabaseEmpty('providers');
        $this->assertAntigravityCleanedUp();
    }

    public function test_mencoba_model_mengirim_satu_pertanyaan_tanpa_alat(): void
    {
        $this->fakeAntigravity(['giliran' => [['Siap']]]);
        $model = $this->geminiModel();

        $this->postJson("/settings/models/{$model->id}/try", ['make_default' => true])->assertOk()->assertExactJson(['name' => 'gemini-a-high']);

        $this->assertSame(['Balas dengan satu kata: siap'], $this->antigravityQuestions());
        $this->assertSame([], $this->antigravityReceived('sesi')->sole()['mcpServers']);
        $this->assertAntigravityCleanedUp();
    }

    public function test_penyedia_langganan_tidak_bisa_dibuat_manual(): void
    {
        $this->post('/settings/providers', ['name' => 'Gemini', 'driver' => 'gemini-subscription'])->assertSessionHasErrors('driver');
    }
}
