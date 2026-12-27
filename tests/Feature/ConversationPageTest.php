<?php

namespace Tests\Feature;

use App\Ai\ChatAgent;
use App\Models\Folder;
use App\Models\ProviderModel;
use App\Models\Setting;
use App\Models\Skill;
use App\Models\ToolServer;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class ConversationPageTest extends TestCase
{
    use RunsTurns;

    public function test_halaman_awal_kosong_tanpa_provider(): void
    {
        $this->get('/')->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Chat', false)
            ->where('conversation', null)
            ->has('models', 0)
            ->where('selectedModelId', null));
    }

    public function test_model_bawaan_dipakai_kalau_model_terakhir_sudah_tidak_ada(): void
    {
        ChatAgent::fake(['Baik']);
        $lama = ProviderModel::factory()->create(['model' => 'lama']);
        $bawaan = ProviderModel::factory()->create(['is_default' => true]);
        $events = $this->events($this->postJson('/turns', ['model_id' => $lama->id, 'text' => 'Halo']));
        $url = "/c/{$events[0]['conversation_id']}";

        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page->where('selectedModelId', $lama->id));
        $lama->provider->delete();

        $this->get($url)->assertInertia(fn (AssertableInertia $page) => $page
            ->where('selectedModelId', $bawaan->id)
            ->where('messages.1.model', 'lama'));
    }

    public function test_isi_jendela_pengelola_hanya_dikirim_kalau_diminta(): void
    {
        Skill::factory()->create(['name' => 'Ringkas']);
        ToolServer::factory()->create(['name' => 'github', 'env' => ['TOKEN' => 'rahasia-123']]);
        Folder::factory()->create(['name' => 'Unduhan']);

        $this->get('/')
            ->assertDontSee('rahasia-123')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->missing('installed')
                ->missing('computer')
                ->reloadOnly('installed', fn (AssertableInertia $page) => $page
                    ->where('installed.skills.0.name', 'Ringkas')
                    ->where('installed.servers.0.name', 'github')
                    ->where('installed.servers.0.env', [['name' => 'TOKEN', 'value' => null]]))
                ->reloadOnly('computer', fn (AssertableInertia $page) => $page
                    ->where('computer.folders.0.name', 'Unduhan')
                    ->where('computer.pcAccess', Setting::pcAccess()->value)
                    ->where('computer.commandAccess', Setting::commandAccess()->value)));
    }
}
