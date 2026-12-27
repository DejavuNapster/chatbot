<?php

namespace Tests\Feature;

use App\Ai\Effort;
use App\Ai\ProviderDriver;
use App\Models\Provider;
use App\Models\ProviderModel;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Models\ConversationMessage;
use Tests\Concerns\FakesAntigravity;
use Tests\Concerns\FakesClaude;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class EffortTest extends TestCase
{
    use FakesAntigravity;
    use FakesClaude;
    use RunsTurns;

    private const CLAUDE_MODELS = [
        ['value' => 'default', 'resolvedModel' => 'claude-opus', 'displayName' => 'Default (recommended)', 'supportedEffortLevels' => ['low', 'max']],
        ['value' => 'opus', 'resolvedModel' => 'claude-opus', 'displayName' => 'Opus 5.6', 'supportedEffortLevels' => ['low', 'medium', 'high', 'xhigh', 'max']],
        ['value' => 'haiku', 'resolvedModel' => 'claude-haiku', 'displayName' => 'Haiku 4.5', 'overflow' => true],
    ];

    public function test_keterangan_model_claude_disimpan_bersama_modelnya(): void
    {
        $this->fakeClaude(['model' => self::CLAUDE_MODELS]);

        $this->postJson('/settings/connections', ['driver' => 'claude-subscription'])->assertCreated();

        $opus = ProviderModel::query()->where('model', 'claude-opus')->sole();
        $haiku = ProviderModel::query()->where('model', 'claude-haiku')->sole();
        $this->assertSame('Opus 5.6', $opus->label);
        $this->assertSame([Effort::Low, Effort::Medium, Effort::High, Effort::ExtraHigh, Effort::Max], $opus->efforts->all());
        $this->assertFalse($opus->is_extra);
        $this->assertSame(['Haiku 4.5', [], true], [$haiku->label, $haiku->efforts->all(), $haiku->is_extra]);
        $this->assertNotNull($haiku->details_at);
    }

    public function test_nama_yang_ditulis_pengguna_tidak_diganti(): void
    {
        $this->fakeClaude(['model' => self::CLAUDE_MODELS]);
        $provider = Provider::factory()->cloud(ProviderDriver::ClaudeSubscription)->create(['api_key' => null]);
        $model = ProviderModel::factory()->for($provider)->create(['model' => 'claude-opus', 'label' => 'Andalan']);

        $this->post("/settings/providers/{$provider->id}/describe")->assertNoContent();

        $this->assertSame('Andalan', $model->refresh()->label);
        $this->assertTrue($model->accepts(Effort::Max));
        $this->assertDatabaseCount('provider_models', 1);
    }

    public function test_keterangan_lm_studio_diambil_dari_alamat_khususnya(): void
    {
        $this->useLmStudio();
        $provider = Provider::factory()->create();
        Http::fake([
            'localhost:1234/v1/models' => Http::response(['data' => [['id' => 'berpikir'], ['id' => 'biasa']]]),
            'localhost:1234/api/v1/models' => Http::response(['models' => [
                ['key' => 'berpikir', 'loaded_instances' => [['config' => ['context_length' => 42752]]], 'max_context_length' => 262144, 'capabilities' => ['vision' => true, 'reasoning' => ['allowed_options' => ['off', 'on']]]],
                ['key' => 'biasa', 'loaded_instances' => [], 'max_context_length' => 8192],
            ]]),
        ]);

        $this->post("/settings/providers/{$provider->id}/fetch-models");

        $berpikir = ProviderModel::query()->where('model', 'berpikir')->sole();
        $this->assertSame([Effort::Off, Effort::On], $berpikir->efforts->all());
        $this->assertSame(42752, $berpikir->context_window);
        $this->assertTrue($berpikir->supports_images);
        $this->assertFalse(ProviderModel::query()->where('model', 'biasa')->sole()->supports_images);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('models.0.efforts', ['off', 'low', 'medium', 'high', 'max']));
        // Belum dimuat, jadi ukurannya belum pasti.
        $this->assertNull(ProviderModel::query()->where('model', 'biasa')->sole()->context_window);
    }

    public function test_keterangan_dari_openrouter_dan_anthropic(): void
    {
        $openRouter = Provider::factory()->cloud(ProviderDriver::OpenAiCompatible)->create(['url' => 'https://openrouter.ai/api/v1']);
        $anthropic = Provider::factory()->cloud(ProviderDriver::Anthropic)->create();
        Http::fake([
            'openrouter.ai/*' => Http::response(['data' => [
                ['id' => 'a', 'context_length' => 128000, 'supported_parameters' => ['tools', 'reasoning_effort']],
                ['id' => 'b', 'supported_parameters' => ['tools']],
            ]]),
            'api.anthropic.com/*' => Http::response(['data' => [
                ['id' => 'claude-x', 'max_input_tokens' => 1000000, 'capabilities' => ['effort' => ['supported' => true, 'low' => ['supported' => true], 'high' => ['supported' => true], 'max' => ['supported' => false]]]],
            ]]),
        ]);

        $this->post("/settings/providers/{$openRouter->id}/fetch-models");
        $this->post("/settings/providers/{$anthropic->id}/fetch-models");

        $models = ProviderModel::query()->get()->mapWithKeys(fn (ProviderModel $model): array => [$model->model => [$model->efforts->all(), $model->context_window]]);
        $this->assertSame([[Effort::Low, Effort::Medium, Effort::High], 128000], $models['a']);
        $this->assertSame([[], null], $models['b']);
        $this->assertSame([[Effort::Low, Effort::High], 1000000], $models['claude-x']);
    }

    public function test_penyedia_yang_mati_tidak_mengganggu_halaman_obrolan(): void
    {
        $model = ProviderModel::factory()->create();
        Http::fake(['*' => Http::failedConnection()]);

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('undescribedProviders', [$model->provider_id]));
        $this->post("/settings/providers/{$model->provider_id}/describe")->assertNoContent();

        $this->assertNull($model->refresh()->details_at);
    }

    public function test_model_yang_belum_dimuat_lm_studio_tetap_punya_keterangan(): void
    {
        $this->useLmStudio();
        $provider = Provider::factory()->create();
        $model = ProviderModel::factory()->for($provider)->create(['model' => 'belum-dimuat']);
        $gone = ProviderModel::factory()->for($provider)->create(['model' => 'tidak-disebut', 'efforts' => [Effort::Low]]);
        Http::fake([
            'localhost:1234/v1/models' => Http::response(['data' => [['id' => 'dimuat']]]),
            'localhost:1234/api/v1/models' => Http::response(['models' => [
                ['key' => 'belum-dimuat', 'loaded_instances' => [], 'capabilities' => ['reasoning' => ['allowed_options' => ['off', 'on']]]],
            ]]),
        ]);

        $this->post("/settings/providers/{$provider->id}/describe")->assertNoContent();

        $this->assertTrue($model->refresh()->accepts(Effort::High));
        $this->assertSame([Effort::Low], $gone->refresh()->efforts->all());
        $this->assertDatabaseCount('provider_models', 2);
    }

    public function test_tingkat_berpikir_dikirim_ke_lm_studio_sebagai_batas_token(): void
    {
        $model = ProviderModel::factory()->create(['efforts' => [Effort::Off, Effort::On]]);
        $this->fakeSteps(['Satu.', 'Dua.', 'Tiga.', 'Empat.', 'Lima.', 'Enam.']);

        foreach (['off', 'low', 'medium', 'high', 'max', null] as $effort) {
            $this->send('Halo', ['effort' => $effort], $model);
        }

        $this->assertSame(
            [['none', null], [null, 512], [null, 2048], [null, 8192], [null, null], [null, null]],
            $this->sent()->map(fn ($request) => [$request['reasoning_effort'] ?? null, $request['thinking_budget_tokens'] ?? null])->all(),
        );
        $this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Halo', 'effort' => 'on'])->assertUnprocessable();
    }

    public function test_tingkat_yang_dilaporkan_model_dikirim_apa_adanya(): void
    {
        $model = ProviderModel::factory()->create(['efforts' => [Effort::Low, Effort::High]]);
        $this->fakeSteps(['Satu.', 'Dua.']);

        $this->send('Halo', ['effort' => 'low'], $model);
        $this->send('Halo', [], $model);

        $this->assertSame([['low', null], [null, null]], $this->sent()->map(fn ($request) => [$request['reasoning_effort'] ?? null, $request['thinking_budget_tokens'] ?? null])->all());
        $this->assertSame(['low', null], ConversationMessage::query()->where('role', 'assistant')->orderBy('id')->get()->map(fn ($answer) => $answer->meta['effort'])->all());
    }

    public function test_effort_dikirim_ke_claude_dan_diingat_percakapannya(): void
    {
        $this->fakeClaude(['giliran' => [['Halo juga.'], ['Tanpa pilihan.']]]);
        $model = $this->claudeModel();
        $model->update(['efforts' => [Effort::Low, Effort::ExtraHigh]]);

        $percakapan = $this->send('Halo', ['effort' => 'xhigh'], $model)[0]['conversation_id'];
        $this->send('Halo', [], $model);

        [$dengan, $tanpa] = $this->claudeReceived('argumen')->all();
        $this->assertSame('xhigh', $dengan[array_search('--effort', $dengan, true) + 1]);
        $this->assertNotContains('--effort', $tanpa);
        $this->get("/c/{$percakapan}")->assertInertia(fn (Assert $page) => $page->where('selectedEffort', 'xhigh'));
    }

    public function test_effort_yang_tidak_didukung_ditolak(): void
    {
        $model = ProviderModel::factory()->create(['efforts' => [Effort::Low]]);

        $this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Halo', 'effort' => 'max'])->assertUnprocessable()
            ->assertJsonPath('message', 'Model ini tidak mendukung tingkat effort itu. Pilih tingkat lain.');
        $this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Halo', 'effort' => 'gila'])->assertUnprocessable();
        $this->assertDatabaseCount('agent_conversations', 0);
    }

    public function test_jawaban_menampilkan_nama_ringkas_modelnya(): void
    {
        $this->fakeAntigravity(['giliran' => [['Halo juga.']]]);
        $model = $this->geminiModel();
        $model->update(['model' => 'gemini-helium-low']);

        $percakapan = $this->send('Halo', [], $model)[0]['conversation_id'];

        $this->get("/c/{$percakapan}")->assertInertia(fn (Assert $page) => $page->where('messages.1.model', 'Gemini Helium'));
    }

    public function test_varian_gemini_tampil_dengan_nama_yang_sama(): void
    {
        $this->fakeAntigravity();
        $rendah = $this->geminiModel();
        $rendah->update(['model' => 'gemini-4-hydrogen-low']);
        $tinggi = ProviderModel::factory()->for($rendah->provider)->create(['model' => 'gemini-4-hydrogen-high']);
        $bernama = ProviderModel::factory()->for($rendah->provider)->create(['model' => 'gemini-4-hydrogen-medium', 'label' => 'Favorit']);

        $this->get('/')->assertInertia(function (Assert $page) use ($rendah, $tinggi, $bernama): void {
            $models = collect($page->toArray()['props']['models'])->keyBy('id');
            $this->assertSame(['Gemini 4 Hydrogen', 'low'], [$models[$rendah->id]['name'], $models[$rendah->id]['variant']]);
            $this->assertSame(['Gemini 4 Hydrogen', 'high'], [$models[$tinggi->id]['name'], $models[$tinggi->id]['variant']]);
            $this->assertSame(['Favorit', null], [$models[$bernama->id]['name'], $models[$bernama->id]['variant']]);
        });
    }
}
