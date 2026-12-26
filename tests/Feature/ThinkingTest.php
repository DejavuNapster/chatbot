<?php

namespace Tests\Feature;

use App\Chat\SendMessage;
use App\Chat\Thinking;
use App\Chat\TurnRegistry;
use App\Models\ProviderModel;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Models\ConversationMessage;
use Tests\Concerns\FakesClaude;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class ThinkingTest extends TestCase
{
    use FakesClaude;
    use RunsTurns;

    public function test_isi_pikiran_dikirim_ke_halaman_lalu_disimpan(): void
    {
        $this->fakeOpenAiCompatible(['Jakarta'], thoughts: ['Ibu kota', ' Indonesia']);

        $events = $this->send('Ibu kota Indonesia?');

        $this->assertSame([
            ['type' => 'thinking', 'delta' => 'Ibu kota'], ['type' => 'thinking', 'delta' => ' Indonesia'],
            ['type' => 'thought', 'seconds' => 1],
            ['type' => 'text', 'delta' => 'Jakarta'],
            ['type' => 'done'],
        ], array_slice($events, 1));
        $this->assertSame('Jakarta', $this->answer()->content);
        $this->assertShows(['text' => 'Ibu kota Indonesia', 'seconds' => 1]);
    }

    public function test_pikiran_setiap_langkah_dipisahkan(): void
    {
        $steps = [
            [['reasoning_content' => 'Perlu dicari.'], ['tool_calls' => [['index' => 0, 'id' => 'a', 'type' => 'function', 'function' => ['name' => 'cari_percakapan', 'arguments' => '{"kata_kunci":"arisan"}']]]]],
            [['reasoning_content' => 'Tidak ada.'], ['content' => 'Tidak ketemu.']],
        ];
        Http::fake(['localhost:1234/*' => function () use (&$steps) {
            $deltas = array_shift($steps);

            return $this->streamed($deltas, $steps === [] ? 'stop' : 'tool_calls');
        }]);

        $this->send('Kapan arisan?');

        $this->assertShows(['text' => "Perlu dicari.\n\nTidak ada.", 'seconds' => 1]);
    }

    public function test_pikiran_tidak_dikirim_lagi_ke_model(): void
    {
        $this->fakeOpenAiCompatible(['Jakarta'], thoughts: ['RAHASIA-PIKIRAN']);

        $percakapan = $this->send('Ibu kota Indonesia?')[0]['conversation_id'];
        $this->send('Yakin?', ['conversation_id' => $percakapan], ProviderModel::factory()->create());

        $this->assertStringNotContainsString('RAHASIA-PIKIRAN', json_encode($this->sent()->map->data()));
    }

    public function test_jawaban_yang_dihentikan_menyimpan_pikirannya(): void
    {
        $this->fakeOpenAiCompatible(['Satu', ' dua'], thoughts: ['Menghitung']);
        $turn = $this->pendingTurn('Hitung');

        foreach (app(SendMessage::class)->handle($turn) as $event) {
            if ($event['type'] === 'text') {
                app(TurnRegistry::class)->requestStop(app(TurnRegistry::class)->active($turn->conversationId)['turn_id']);
            }
        }

        $this->assertTrue($this->answer()->meta['stopped']);
        $this->assertSame('Menghitung', $this->answer()->meta['thinking']['text']);
    }

    public function test_yang_dihentikan_sebelum_menjawab_tetap_menampilkan_pikirannya(): void
    {
        $this->fakeOpenAiCompatible(['Satu'], thoughts: ['Menghitung', ' lagi']);
        $turn = $this->pendingTurn('Hitung');

        foreach (app(SendMessage::class)->handle($turn) as $event) {
            if ($event['type'] === 'thinking') {
                app(TurnRegistry::class)->requestStop(app(TurnRegistry::class)->active($turn->conversationId)['turn_id']);
            }
        }

        $this->assertShows(['text' => 'Menghitung', 'seconds' => 1]);

        $this->send('Lanjut', ['conversation_id' => $turn->conversationId], $turn->model);

        $this->assertSame(
            ['Hitung', '(Pesan ini tidak sempat dijawab karena dihentikan atau gagal.)', 'Lanjut'],
            collect($this->sent()->last()['messages'])->where('role', '!=', 'system')->pluck('content')->values()->all(),
        );
    }

    public function test_jawaban_lama_menampilkan_pikiran_dari_langkahnya(): void
    {
        $this->fakeOpenAiCompatible(['Jakarta'], thoughts: ['Ibu kota']);
        $this->send('Ibu kota Indonesia?');
        $answer = $this->answer();
        $answer->update(['meta' => collect($answer->meta)->except('thinking')->all()]);

        $this->assertShows(['text' => 'Ibu kota', 'seconds' => null]);
    }

    public function test_jawaban_tanpa_berpikir_tidak_punya_isi_pikiran(): void
    {
        $this->fakeOpenAiCompatible(['Halo']);

        $this->send('Halo');

        $this->assertShows(null);
    }

    public function test_claude_diminta_mengirim_ringkasan_pikirannya(): void
    {
        $thinking = fn (string $text): array => ['kejadian' => ['type' => 'stream_event', 'event' => ['type' => 'content_block_delta', 'delta' => ['type' => 'thinking_delta', 'thinking' => $text]]]];
        $this->fakeClaude(['giliran' => [[[$thinking('Saya hitung'), $thinking(' dulu.'), 'Dua.']]]]);

        $this->send('1+1?', [], $this->claudeModel());

        $arguments = $this->claudeReceived('argumen')->first();
        $this->assertSame(['showThinkingSummaries' => true], json_decode($arguments[array_search('--settings', $arguments, true) + 1], true));
        $this->assertShows(['text' => 'Saya hitung dulu.', 'seconds' => 1]);
    }

    public function test_lamanya_hanya_menghitung_waktu_berpikir(): void
    {
        $this->freezeTime();
        $thinking = new Thinking;

        $thinking->add('Satu.');
        $this->travel(12)->seconds();
        $this->assertSame(12, $thinking->end());
        $this->assertNull($thinking->end());

        // Alatnya bekerja selama satu menit.
        $this->travel(60)->seconds();
        $this->assertSame("\n\nDua.", $thinking->add('Dua.'));
        $this->travel(3)->seconds();

        $this->assertSame(['thinking' => ['text' => "Satu.\n\nDua.", 'seconds' => 15]], $thinking->meta());
    }

    public function test_jawaban_yang_dilanjutkan_meneruskan_pikiran_sebelumnya(): void
    {
        $this->freezeTime();
        $thinking = new Thinking(['text' => 'Sebelum dijeda.', 'seconds' => 4]);

        $this->assertSame(['thinking' => ['text' => 'Sebelum dijeda.', 'seconds' => 4]], $thinking->meta());

        $thinking->add('Sesudahnya.');
        $this->travel(2)->seconds();

        $this->assertSame(['thinking' => ['text' => "Sebelum dijeda.\n\nSesudahnya.", 'seconds' => 6]], $thinking->meta());
    }

    public function test_lamanya_tetap_tercatat_walaupun_isinya_tidak_dikirim(): void
    {
        $this->freezeTime();
        $thinking = new Thinking;

        $this->assertSame([], $thinking->meta());

        $thinking->add('');
        $this->travel(5)->seconds();

        $this->assertSame(['thinking' => ['text' => '', 'seconds' => 5]], $thinking->meta());
    }

    private function answer(): ConversationMessage
    {
        return ConversationMessage::query()->where('role', 'assistant')->orderByDesc('id')->firstOrFail();
    }

    /**
     * @param  array{text: string, seconds: ?int}|null  $thinking
     */
    private function assertShows(?array $thinking): void
    {
        $this->get('/c/'.$this->answer()->conversation_id)->assertInertia(fn (Assert $page) => $page->where('messages.1.thinking', $thinking));
    }
}
