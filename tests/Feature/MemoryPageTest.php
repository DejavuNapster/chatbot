<?php

namespace Tests\Feature;

use App\Memory\MemoryChangeStatus;
use App\Memory\MemoryStore;
use App\Models\Memory;
use App\Models\MemoryChange;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Models\ConversationMessage;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class MemoryPageTest extends TestCase
{
    use RunsTurns;

    public function test_halaman_ingatan_menampilkan_isi_asal_dan_pemakaian(): void
    {
        $percakapan = $this->pendingTurn('Obrolan soal kopi')->conversationId;
        Memory::factory()->create(['text' => 'Suka kopi', 'conversation_id' => $percakapan]);
        Memory::factory()->localOnly()->create(['text' => 'Tabungan']);

        $this->get('/memories')->assertInertia(fn (Assert $page) => $page
            ->component('Memories')
            ->where('used', 17)
            ->where('limits', ['fact' => 300, 'total' => 8000])
            ->has('memories', 2)
            ->where('memories.0.text', 'Tabungan')
            ->where('memories.0.local_only', true)
            ->where('memories.0.conversation', null)
            ->where('memories.1.conversation', ['id' => $percakapan, 'title' => 'Obrolan soal kopi']));
    }

    public function test_pengguna_menambah_mengubah_dan_menghapus_ingatan(): void
    {
        $this->post('/memories', ['text' => '  Suka   kopi ', 'local_only' => true])->assertRedirect();
        $memory = Memory::query()->sole();
        $this->assertSame(['Suka kopi', true, null], [$memory->text, $memory->local_only, $memory->conversation_id]);

        $this->patch("/memories/{$memory->id}", ['text' => 'Suka teh'])->assertRedirect();
        $this->patch("/memories/{$memory->id}", ['local_only' => false])->assertRedirect();
        $this->assertSame(['Suka teh', false], [$memory->refresh()->text, $memory->local_only]);

        $this->delete("/memories/{$memory->id}")->assertRedirect();
        $this->assertModelMissing($memory);
    }

    public function test_ingatan_yang_tidak_sah_ditolak_dengan_penjelasan(): void
    {
        config(['chat.memory.max_total_length' => 40]);
        $memory = Memory::factory()->create(['text' => 'Suka kopi']);
        Memory::factory()->create(['text' => 'Suka teh']);

        $this->post('/memories', ['text' => ' '])->assertSessionHasErrors(['text' => 'Isi ingatannya.']);
        $this->post('/memories', ['text' => str_repeat('a', 301)])->assertSessionHasErrors(['text' => 'Maksimal 300 huruf.']);
        $this->post('/memories', ['text' => 'suka kopi.'])->assertSessionHasErrors(['text' => 'Ini sudah diingat.']);
        $this->post('/memories', ['text' => 'Bekerja di gardu induk Sanggau'])->assertSessionHasErrors(['text' => 'Ingatan penuh. Hapus atau persingkat ingatan lain dulu.']);
        $this->patch("/memories/{$memory->id}", ['text' => 'Suka teh'])->assertSessionHasErrors(['text' => 'Ini sudah diingat.']);
        $this->patch("/memories/{$memory->id}", ['text' => ''])->assertSessionHasErrors(['text' => 'Isi ingatannya.']);
        $this->patch("/memories/{$memory->id}", ['text' => 'Suka kopi.'])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('memories', 2);
    }

    public function test_perubahan_ingatan_dan_sumber_tampil_di_bawah_jawaban(): void
    {
        [$lama, $percakapan] = $this->conversationWithChange();
        $change = MemoryChange::query()->sole();
        $hilang = (string) str()->uuid7();
        $jawaban = ConversationMessage::query()->findOrFail($change->message_id);
        $jawaban->update(['meta' => [...$jawaban->meta, 'sources' => [$hilang, $lama]]]);

        $this->get("/c/{$percakapan}")->assertInertia(fn (Assert $page) => $page
            ->where('messages.0.memory_changes', [])
            ->where('messages.1.memory_changes', [[
                'id' => $change->id,
                'action' => 'save',
                'status' => 'applied',
                'text' => 'Pengguna suka teh.',
                'before' => null,
                'memory_id' => $change->memory_id,
                'local_only' => false,
                'can_undo' => true,
            ]])
            ->where('messages.1.sources', [['id' => $lama, 'title' => 'Obrolan lama']]));
    }

    public function test_tombol_di_bawah_jawaban_membatalkan_dan_menyetujui(): void
    {
        $this->conversationWithChange();
        $tersimpan = MemoryChange::query()->sole();
        $kopi = Memory::factory()->create(['text' => 'Suka kopi']);
        $usulan = app(MemoryStore::class)->proposeForgetting($tersimpan->conversation_id, $kopi);

        $this->post("/memory-changes/{$tersimpan->id}/cancel")->assertRedirect()->assertSessionMissing('problem');
        $this->post("/memory-changes/{$usulan->id}/accept")->assertRedirect();

        $this->assertDatabaseEmpty('memories');
        $this->assertSame(MemoryChangeStatus::Cancelled, $tersimpan->refresh()->status);
        $this->assertSame(MemoryChangeStatus::Applied, $usulan->refresh()->status);
    }

    public function test_pembatalan_ditolak_kalau_ingatannya_sudah_berubah_lagi(): void
    {
        $this->conversationWithChange();
        $change = MemoryChange::query()->sole();
        $change->memory->update(['text' => 'Pengguna suka teh hijau.']);

        $this->post("/memory-changes/{$change->id}/cancel")
            ->assertSessionHas('problem', 'Ingatan ini sudah berubah lagi. Atur lewat halaman Ingatan.');

        $this->assertSame('Pengguna suka teh hijau.', Memory::query()->sole()->text);
    }

    public function test_menghapus_percakapan_tidak_menghapus_ingatannya(): void
    {
        [, $percakapan] = $this->conversationWithChange();

        $this->delete("/c/{$percakapan}")->assertRedirect('/');

        $this->assertDatabaseEmpty('memory_changes');
        $this->assertNull(Memory::query()->sole()->conversation_id);
    }

    /**
     * @return array{string, string} percakapan lama, dan percakapan yang menyimpan satu ingatan
     */
    private function conversationWithChange(): array
    {
        $lama = $this->pendingTurn('Obrolan lama')->conversationId;
        $this->fakeSteps([[['simpan_ingatan', ['fakta' => 'Pengguna suka teh.']]], 'Baik.']);
        $turn = $this->pendingTurn('Saya suka teh');
        $this->events($this->postJson('/turns', ['model_id' => $turn->model->id, 'text' => 'Saya suka teh', 'conversation_id' => $turn->conversationId]));

        return [$lama, $turn->conversationId];
    }
}
