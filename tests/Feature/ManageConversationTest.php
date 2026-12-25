<?php

namespace Tests\Feature;

use App\Ai\ChatAgent;
use App\Chat\TurnRegistry;
use App\Models\ProviderModel;
use App\Models\Upload;
use App\Pc\CommandLock;
use App\Pc\CommandStatus;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Models\Conversation;
use Tests\Concerns\MakesCommands;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class ManageConversationTest extends TestCase
{
    use MakesCommands;
    use RunsTurns;

    public function test_judul_bisa_diubah_tanpa_mengubah_urutan(): void
    {
        $turn = $this->pendingTurn('Lama');
        $sebelum = Conversation::query()->sole()->updated_at;
        $this->travel(5)->minutes();

        $this->patch("/c/{$turn->conversationId}", ['title' => 'Judul baru'])->assertSessionHasNoErrors();

        $conversation = Conversation::query()->sole();
        $this->assertSame('Judul baru', $conversation->title);
        $this->assertTrue($sebelum->equalTo($conversation->updated_at));
    }

    public function test_menghapus_percakapan_ikut_menghapus_pesan_dan_file(): void
    {
        Storage::fake(Upload::DISK);
        ChatAgent::fake(['Baik']);
        $upload = Upload::factory()->create();
        Storage::disk(Upload::DISK)->put($upload->path, 'isi');
        $lain = Upload::factory()->create(['conversation_id' => 'percakapan-lain']);
        $events = $this->events($this->postJson('/turns', [
            'model_id' => ProviderModel::factory()->create()->id, 'text' => 'Halo', 'upload_ids' => [$upload->id],
        ]));

        $this->delete("/c/{$events[0]['conversation_id']}")->assertRedirect('/');

        $this->assertDatabaseEmpty('agent_conversations');
        $this->assertDatabaseEmpty('agent_conversation_messages');
        $this->assertSame([$lain->id], Upload::query()->pluck('id')->all());
        Storage::disk(Upload::DISK)->assertMissing($upload->path);
    }

    public function test_percakapan_yang_sedang_dijawab_tidak_dihapus(): void
    {
        $conversation = $this->pendingTurn()->conversationId;
        $this->mock(TurnRegistry::class)->shouldReceive('active')->with($conversation)->andReturn(['id' => 'giliran']);

        $this->from("/c/{$conversation}")->delete("/c/{$conversation}")
            ->assertRedirect("/c/{$conversation}")
            ->assertSessionHas('problem', 'Percakapan ini masih bekerja. Tunggu sampai selesai atau hentikan dulu.');

        $this->assertDatabaseCount('agent_conversations', 1);
    }

    public function test_perintah_yang_sedang_berjalan_menahan_penghapusan(): void
    {
        $conversation = $this->pendingTurn()->conversationId;
        $command = $this->command('Get-Date', ['conversation_id' => $conversation, 'status' => CommandStatus::Running, 'started_at' => now()]);

        // Selama perintahnya berjalan, kuncinya dipegang proses lain.
        app(CommandLock::class)->during(fn () => $this->delete("/c/{$conversation}")->assertSessionHas('problem'));
        $this->assertModelExists($command);

        // Tanpa kunci, perintahnya tertinggal karena aplikasi mati.
        $this->delete("/c/{$conversation}")->assertRedirect('/');
        $this->assertDatabaseEmpty('agent_conversations');
    }
}
