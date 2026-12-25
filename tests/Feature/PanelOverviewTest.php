<?php

namespace Tests\Feature;

use App\Ai\ProviderDriver;
use App\Models\Memory;
use App\Models\Provider;
use App\Models\Skill;
use App\Models\Upload;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Models\ConversationMessage;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class PanelOverviewTest extends TestCase
{
    use RunsTurns;

    public function test_ringkasan_menghitung_isi_aplikasi(): void
    {
        $this->pendingTurn();
        Memory::factory()->count(2)->create();
        Skill::factory()->create();
        Upload::factory()->create(['size' => 1000]);
        Upload::factory()->create(['size' => 500]);
        Provider::factory()->create();
        Provider::factory()->cloud(ProviderDriver::ClaudeSubscription)->create(['name' => 'Claude', 'api_key' => null]);
        Provider::factory()->cloud(ProviderDriver::GeminiSubscription)->create(['api_key' => null, 'is_active' => false]);

        $this->get('/panel')->assertInertia(fn (Assert $page) => $page
            ->component('Panel/Overview')
            ->where('counts', ['conversations' => 1, 'memories' => 2, 'skills' => 1])
            ->where('storage.uploads', 1500)
            ->where('accounts', [['driver' => 'claude-subscription', 'name' => 'Claude']]));
    }

    public function test_jawaban_dihitung_per_hari_dan_per_model_selama_tiga_puluh_hari(): void
    {
        $this->travelTo('2026-12-26 10:00:00');
        $this->answer('claude-a', '2026-12-26 00:00:01');
        $this->answer('claude-a', '2026-12-25 23:59:59');
        $this->answer('gemini-a', '2026-11-27 00:00:00');
        $this->answer('gemini-a', '2026-11-26 23:59:59');
        $this->answer('gemini-a', '2026-12-26 09:00:00', ['status' => 'failed']);
        $this->answer(null, '2026-12-26 09:00:00', ['role' => 'user']);

        $this->get('/panel')->assertInertia(fn (Assert $page) => $page
            ->has('days', 30)
            ->where('days.0', ['date' => '2026-11-27', 'answers' => 1])
            ->where('days.1', ['date' => '2026-11-28', 'answers' => 0])
            ->where('days.28', ['date' => '2026-12-25', 'answers' => 1])
            ->where('days.29', ['date' => '2026-12-26', 'answers' => 1])
            ->where('models', [['name' => 'claude-a', 'answers' => 2], ['name' => 'gemini-a', 'answers' => 1]]));
    }

    /**
     * @param  array<string, string>  $attributes
     */
    private function answer(?string $model, string $time, array $attributes = []): void
    {
        ConversationMessage::query()->forceCreate([
            'id' => (string) Str::uuid7(), 'conversation_id' => 'percakapan-1', 'participant_type' => 'pengguna', 'participant_id' => 1, 'agent' => 'obrolan',
            'role' => 'assistant', 'content' => 'Isi', 'attachments' => [], 'steps' => [], 'usage' => [], 'meta' => ['model' => $model],
            'status' => 'completed', 'created_at' => $time, 'updated_at' => $time, ...$attributes,
        ]);
    }
}
