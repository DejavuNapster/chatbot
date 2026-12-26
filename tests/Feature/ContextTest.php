<?php

namespace Tests\Feature;

use Tests\Concerns\FakesAntigravity;
use Tests\Concerns\FakesClaude;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class ContextTest extends TestCase
{
    use FakesAntigravity;
    use FakesClaude;
    use RunsTurns;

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

        $this->assertSame(500_000, $model->refresh()->context_window);
    }
}
