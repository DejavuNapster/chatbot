<?php

namespace Tests\Feature;

use App\Ai\Effort;
use App\Chat\TurnRegistry;
use App\Models\Command;
use App\Models\ConversationSummary;
use App\Models\ProviderModel;
use App\Models\Upload;
use App\Pc\CommandStatus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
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
        $this->assertSame([10_000, 8_000, false], [$konteks['window'], $konteks['limit'], $konteks['can_compact']]);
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

    public function test_percakapan_yang_hampir_penuh_diringkas_sebelum_menjawab(): void
    {
        [$percakapan, $model] = $this->longConversation();
        $this->fakeSteps(['Pompa di Sanggau merek Tirtajaya.', 'Tirtajaya.']);

        $events = $this->send('Merek pompanya?', ['conversation_id' => $percakapan], $model);

        $this->assertSame(['type' => 'compacting', 'step' => 1, 'steps' => 1], collect($events)->firstWhere('type', 'compacting'));
        $this->assertSame('done', last($events)['type']);
        [$meringkas, $menjawab] = $this->sent()->all();
        $this->assertStringContainsString('Pesan nomor 1 ', $meringkas['messages'][1]['content']);
        $this->assertArrayNotHasKey('tools', $meringkas->data());
        $terkirim = json_encode($menjawab['messages']);
        $this->assertStringContainsString('Pompa di Sanggau merek Tirtajaya.', $terkirim);
        $this->assertStringNotContainsString('Pesan nomor 1 ', $terkirim);
        $this->assertStringContainsString('Pesan nomor 20 ', $terkirim);

        $ringkasan = ConversationSummary::query()->sole();
        $this->assertTrue($ringkasan->is_local);
        $this->assertLessThan($ringkasan->tokens_before, $ringkasan->tokens_after);
        // Pesan aslinya tetap ada, dan penandanya tampil di bawah pesan terakhir yang diringkas.
        $this->get("/c/{$percakapan}")->assertInertia(function (Assert $page) use ($ringkasan): void {
            $messages = collect($page->toArray()['props']['messages']);
            $this->assertCount(22, $messages);
            $this->assertSame($ringkasan->text, $messages->firstWhere('id', $ringkasan->through_message_id)['summaries'][0]['text']);
        });
    }

    public function test_bagian_yang_panjang_diringkas_bertahap(): void
    {
        [$percakapan, $model] = $this->longConversation(messages: 40);
        $this->fakeSteps(array_map(fn (int $number): string => "Ringkasan {$number}.", range(1, 9)));

        $events = $this->events($this->postJson("/c/{$percakapan}/compact", ['model_id' => $model->id]));

        $steps = collect($events)->where('type', 'compacting');
        $this->assertGreaterThan(1, $steps->count());
        $this->assertSame($steps->count(), $steps->first()['steps']);
        $this->assertStringContainsString("Ringkasan sebelumnya:\nRingkasan 1.", $this->sent()[1]['messages'][1]['content']);
        $this->assertSame("Ringkasan {$steps->count()}.", ConversationSummary::query()->sole()->text);
    }

    public function test_claude_meringkas_tanpa_alat_dan_dengan_effort_terendah(): void
    {
        [$percakapan] = $this->longConversation();
        $this->fakeClaude(['giliran' => [['Ringkasan Claude.']]]);
        $model = $this->claudeModel();
        $model->update(['efforts' => [Effort::Low, Effort::High]]);

        $events = $this->events($this->postJson("/c/{$percakapan}/compact", ['model_id' => $model->id]));

        $this->assertSame('done', last($events)['type']);
        $this->assertSame(['Ringkasan Claude.', false], [ConversationSummary::query()->sole()->text, ConversationSummary::query()->sole()->is_local]);
        $argumen = $this->claudeReceived('argumen')->sole();
        $this->assertSame('low', $argumen[array_search('--effort', $argumen, true) + 1]);
        $this->assertEmpty($this->claudeReceived('alat'));
        $this->assertClaudeCleanedUp();
    }

    public function test_ringkasan_yang_dihentikan_tidak_disimpan(): void
    {
        [$percakapan, $model] = $this->longConversation();
        Http::fake(['localhost:1234/*' => function () use ($percakapan) {
            app(TurnRegistry::class)->requestStop(app(TurnRegistry::class)->active($percakapan)['turn_id']);

            return $this->streamed([['content' => 'Baru separuh']], 'stop');
        }]);

        $events = $this->send('Halo', ['conversation_id' => $percakapan], $model);

        $this->assertSame('stopped', last($events)['type']);
        $this->assertCount(1, $this->sent());
        $this->assertDatabaseCount('conversation_summaries', 0);
    }

    public function test_model_online_tidak_menerima_data_lokal_saat_meringkas(): void
    {
        [$percakapan] = $this->longConversation();
        $model = $this->onlineModel();
        $model->update(['context_window' => 4_000]);
        ConversationMessage::query()->where('conversation_id', $percakapan)->where('role', 'assistant')->orderBy('id')->first()
            ->update(['content' => 'Isi brankas: rahasia.', 'meta' => ['secret' => true]]);
        ConversationSummary::query()->create([
            'conversation_id' => $percakapan, 'through_message_id' => ConversationMessage::query()->min('id'),
            'model' => 'lokal', 'is_local' => true, 'text' => 'Ringkasan rahasia.', 'tokens_before' => 1, 'tokens_after' => 1,
        ]);
        $this->fakeSteps(array_fill(0, 9, 'Ringkasan online.'), 'openrouter.ai/*');

        $this->events($this->postJson("/c/{$percakapan}/compact", ['model_id' => $model->id]));

        $this->assertFalse(ConversationSummary::query()->latest('id')->first()->is_local);
        $this->assertStringNotContainsString('rahasia', json_encode($this->sent()->map(fn ($request) => $request->data())));
    }

    public function test_gagal_meringkas_tetap_menjawab_kalau_masih_muat(): void
    {
        [$percakapan, $model] = $this->longConversation(window: 100_000);
        config(['chat.context.compact_tokens' => 1_000]);
        Http::fake(['localhost:1234/*' => Http::sequence()->push('', 500)->whenEmpty($this->streamed([['content' => 'Masih muat.']], 'stop'))]);

        $events = $this->send('Halo', ['conversation_id' => $percakapan], $model);

        $this->assertSame('done', last($events)['type']);
        $this->assertDatabaseCount('conversation_summaries', 0);
    }

    public function test_gagal_meringkas_dan_tidak_muat_bisa_dicoba_lagi(): void
    {
        [$percakapan, $model] = $this->longConversation(window: 2_000);
        Http::fake(['localhost:1234/*' => Http::response('', 500)]);

        $events = $this->send('Halo', ['conversation_id' => $percakapan], $model);

        $this->assertSame('failed', last($events)['type']);
        $this->get("/c/{$percakapan}")->assertInertia(fn (Assert $page) => $page->where('messages.21.status', 'failed'));
    }

    public function test_percakapan_pendek_tidak_perlu_diringkas(): void
    {
        $this->fakeSteps(['Halo juga.']);
        $percakapan = $this->send('Halo')[0]['conversation_id'];

        $events = $this->events($this->postJson("/c/{$percakapan}/compact", ['model_id' => ProviderModel::query()->sole()->id]));

        $this->assertSame(['started', 'done'], array_column($events, 'type'));
        $this->assertDatabaseCount('conversation_summaries', 0);
    }

    public function test_usulan_yang_menunggu_menghalangi_ringkasan(): void
    {
        [$percakapan, $model] = $this->longConversation();
        Command::query()->create([
            'conversation_id' => $percakapan, 'message_id' => ConversationMessage::query()->max('id'), 'tool_call_id' => 'panggilan-1', 'arguments' => [],
            'command' => 'Get-Date', 'purpose' => 'Melihat jam', 'folder' => 'C:\\', 'risks' => [], 'is_local' => true, 'status' => CommandStatus::Pending,
        ]);

        $this->postJson("/c/{$percakapan}/compact", ['model_id' => $model->id])->assertUnprocessable();
    }

    public function test_menghapus_percakapan_ikut_menghapus_ringkasannya(): void
    {
        [$percakapan, $model] = $this->longConversation();
        $this->fakeSteps(array_fill(0, 9, 'Ringkasan.'));
        $this->events($this->postJson("/c/{$percakapan}/compact", ['model_id' => $model->id]));
        $this->assertDatabaseCount('conversation_summaries', 1);

        $this->delete("/c/{$percakapan}");

        $this->assertDatabaseCount('conversation_summaries', 0);
    }

    /**
     * Percakapan dengan pesan-pesan panjang, tanpa memanggil model.
     *
     * @return array{string, ProviderModel}
     */
    private function longConversation(int $messages = 20, int $window = 5_000): array
    {
        $model = ProviderModel::factory()->create(['context_window' => $window]);
        $percakapan = $this->pendingTurn(model: $model)->conversationId;

        foreach (range(1, $messages) as $number) {
            ConversationMessage::query()->create([
                'id' => (string) Str::uuid7(), 'conversation_id' => $percakapan, 'agent' => 'ChatAgent',
                'role' => $number % 2 === 1 ? 'user' : 'assistant', 'content' => "Pesan nomor {$number} ".str_repeat('isi panjang ', 40),
                'attachments' => [], 'steps' => [], 'usage' => [], 'meta' => [], 'status' => 'completed',
            ]);
        }

        return [$percakapan, $model];
    }

    /**
     * @return array{tokens: int, window: ?int, limit: int, can_compact: bool}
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
