<?php

namespace Tests\Feature;

use App\Ai\ChatAgent;
use App\Models\ProviderModel;
use App\Models\Upload;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Models\Conversation;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class ManageConversationTest extends TestCase
{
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
}
