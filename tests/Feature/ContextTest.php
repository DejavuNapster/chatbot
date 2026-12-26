<?php

namespace Tests\Feature;

use App\Models\ProviderModel;
use App\Models\Upload;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Models\ConversationMessage;
use Tests\Concerns\FakesAntigravity;
use Tests\Concerns\FakesClaude;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class ContextTest extends TestCase
{
    use FakesAntigravity;
    use FakesClaude;
    use RunsTurns;

    public function test_pemakaian_konteks_dihitung_dari_laporan_model_itu_sendiri(): void
    {
        $model = ProviderModel::factory()->create(['context_window' => 10_000]);
        $this->fakeSteps(['Halo juga.']);
        $this->reportedTokens = 3_000;
        $percakapan = $this->send('Halo', [], $model)[0]['conversation_id'];

        $konteks = $this->context($percakapan, $model);

        $this->assertSame(3_000, $this->lastAnswer()->meta['prompt']['tokens']);
        // Bertambah sedikit karena jawabannya sekarang ikut di riwayat.
        $this->assertGreaterThan(3_000, $konteks['tokens']);
        $this->assertLessThan(3_100, $konteks['tokens']);
        $this->assertSame([10_000, 8_000], [$konteks['window'], $konteks['limit']]);
    }

    public function test_langkah_yang_memakai_alat_dan_gambar_tidak_dipakai_sebagai_patokan(): void
    {
        $model = ProviderModel::factory()->vision()->create();
        $this->fakeSteps([[['cari_percakapan', ['kata_kunci' => 'pompa']]], 'Tidak ada.', 'Itu pompa.']);
        $this->reportedTokens = 3_000;

        $percakapan = $this->send('Pompa?', [], $model)[0]['conversation_id'];
        $this->assertArrayNotHasKey('prompt', $this->lastAnswer()->meta);
        $sebelum = $this->context($percakapan, $model)['tokens'];

        $foto = Upload::factory()->image()->create();
        Storage::fake(Upload::DISK)->put($foto->path, 'gambar');
        $this->send('Ini apa?', ['conversation_id' => $percakapan, 'upload_ids' => [$foto->id]], $model);
        $this->assertArrayNotHasKey('prompt', $this->lastAnswer()->meta);
        $this->assertGreaterThan($sebelum + 1_500, $this->context($percakapan, $model)['tokens']);
    }

    public function test_claude_melaporkan_token_konteks_dan_kuota(): void
    {
        $this->travelTo('2026-12-26 10:00');
        $this->fakeClaude(['token' => 5_000, 'konteks' => 1_000_000, 'giliran' => [[[
            'Halo juga.',
            ['kejadian' => ['type' => 'rate_limit_event', 'rate_limit_info' => ['status' => 'allowed', 'unifiedWindows' => [
                'five_hour' => ['utilization' => 0.25, 'resetsAt' => now()->addHours(3)->getTimestamp(), 'status' => 'allowed'],
                'seven_day' => ['utilization' => 0.5, 'resetsAt' => now()->addDays(3)->getTimestamp(), 'status' => 'allowed'],
            ]]]],
        ]]]]);
        $model = $this->claudeModel();

        $this->getJson('/settings/accounts/claude-subscription/usage')->assertExactJson(['usage' => null]);
        $this->send('Halo', [], $model);

        $this->assertSame(5_000, $this->lastAnswer()->meta['prompt']['tokens']);
        $this->assertSame(1_000_000, $model->refresh()->context_window);
        $lima = ['period' => 'five_hour', 'remaining' => 0.75, 'resets_at' => now()->addHours(3)->getTimestamp()];
        $minggu = ['period' => 'seven_day', 'remaining' => 0.5, 'resets_at' => now()->addDays(3)->getTimestamp()];
        $this->assertEquals([$lima, $minggu], $this->getJson('/settings/accounts/claude-subscription/usage')->json('usage'));

        // Kalau waktunya sudah lewat, kuotanya sudah penuh lagi walaupun belum ada laporan baru.
        $this->travel(4)->hours();
        $this->assertEquals([['period' => 'five_hour', 'remaining' => 1, 'resets_at' => null], $minggu], $this->getJson('/settings/accounts/claude-subscription/usage')->json('usage'));
    }

    public function test_gemini_melaporkan_token_langkah_pertama_dan_konteks(): void
    {
        $this->fakeAntigravity(['token' => 4_000, 'konteks' => 500_000, 'giliran' => [[[['alat', 'cari_percakapan', ['kata_kunci' => 'pompa']]], 'Tidak ada.']]]);
        $model = $this->geminiModel();

        $this->send('Halo', [], $model);

        $this->assertSame(4_000, $this->lastAnswer()->meta['prompt']['tokens']);
        $this->assertSame(500_000, $model->refresh()->context_window);
    }

    public function test_ukuran_lm_studio_mengikuti_yang_sedang_dimuat(): void
    {
        $this->useLmStudio();
        $model = ProviderModel::factory()->create(['model' => 'lokal', 'context_window' => 4_096]);
        $percakapan = $this->pendingTurn(model: $model)->conversationId;
        Http::fake(['localhost:1234/api/v1/models' => Http::sequence()
            ->push(['models' => [['key' => 'lokal', 'loaded_instances' => [['config' => ['context_length' => 42_752]]]]]])
            ->pushFailedConnection()]);

        $this->assertSame(42_752, $this->context($percakapan, $model)['window']);
        $this->assertSame(42_752, $this->context($percakapan, $model)['window']);
    }

    /**
     * @return array{tokens: int, window: ?int, limit: int}
     */
    private function context(string $conversationId, ProviderModel $model): array
    {
        return $this->getJson("/c/{$conversationId}/context?model_id={$model->id}")->assertOk()->json();
    }

    private function lastAnswer(): ConversationMessage
    {
        return ConversationMessage::query()->where('role', 'assistant')->orderByDesc('id')->first();
    }
}
