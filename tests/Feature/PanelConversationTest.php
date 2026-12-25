<?php

namespace Tests\Feature;

use App\Chat\TurnRegistry;
use App\Models\Memory;
use App\Models\Upload;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Models\Conversation;
use Tests\Concerns\MakesCommands;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class PanelConversationTest extends TestCase
{
    use MakesCommands;
    use RunsTurns;

    public function test_pencarian_membaca_judul_dan_isi_pesan(): void
    {
        $this->fakeSteps(['Pakai gula 100% aren.', 'Siram Selasa.']);
        $coffee = $this->send('Resep kopi')[0]['conversation_id'];
        $this->travel(1)->minutes();
        $garden = $this->send('Jadwal kebun')[0]['conversation_id'];

        $found = fn (string $search): array => array_column($this->get('/panel/conversations?'.http_build_query(['search' => $search]))->inertiaProps('conversations.data'), 'id');

        $this->assertSame([$garden, $coffee], $found(''));
        $this->assertSame([$coffee], $found('KOPI'));
        $this->assertSame([$garden], $found('selasa'));
        $this->assertSame([$coffee], $found('100%'));
        $this->assertSame([], $found('_____________________________________'));
    }

    public function test_daftar_dibagi_per_dua_puluh_lima(): void
    {
        foreach (range(1, 26) as $number) {
            $this->pendingTurn("Percakapan {$number}");
        }

        $this->get('/panel/conversations?search=percakapan&page=2')->assertInertia(fn (Assert $page) => $page
            ->component('Panel/Conversations')
            ->has('conversations.data', 1)
            ->where('conversations.last_page', 2)
            ->where('conversations.prev_page_url', fn (string $url): bool => str_contains($url, 'search=percakapan')));
    }

    public function test_beberapa_percakapan_dihapus_beserta_filenya_tetapi_ingatannya_tetap(): void
    {
        Storage::fake(Upload::DISK);
        [$first, $second, $kept] = array_map(fn (string $text): string => $this->pendingTurn($text)->conversationId, ['Satu', 'Dua', 'Tiga']);
        $upload = Upload::factory()->create(['conversation_id' => $first]);
        Storage::disk(Upload::DISK)->put($upload->path, 'isi');
        $this->command('Get-Date', ['conversation_id' => $second]);
        Memory::factory()->create();

        $this->delete('/panel/conversations', ['ids' => [$first, $second]])->assertSessionHas('notice', '2 percakapan dihapus.');

        $this->assertSame([$kept], Conversation::query()->pluck('id')->all());
        Storage::disk(Upload::DISK)->assertMissing($upload->path);
        $this->assertDatabaseEmpty('uploads');
        $this->assertDatabaseEmpty('commands');
        $this->assertDatabaseCount('memories', 1);
    }

    public function test_percakapan_yang_masih_bekerja_tidak_dihapus(): void
    {
        $answering = $this->pendingTurn('Sedang dijawab')->conversationId;
        $this->mock(TurnRegistry::class)->shouldReceive('active')->andReturnUsing(fn (string $id): ?array => $id === $answering ? ['id' => 'giliran'] : null);
        $idle = $this->pendingTurn('Selesai')->conversationId;

        $this->delete('/panel/conversations', ['ids' => [$answering, $idle]])
            ->assertSessionHas('notice', '1 percakapan dihapus.')
            ->assertSessionHas('problem', '1 percakapan tidak dihapus karena masih bekerja. Tunggu sampai selesai atau hentikan dulu.');

        $this->assertSame([$answering], Conversation::query()->pluck('id')->all());
    }
}
