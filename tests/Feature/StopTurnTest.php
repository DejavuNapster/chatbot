<?php

namespace Tests\Feature;

use App\Ai\ChatAgent;
use App\Chat\SendMessage;
use App\Chat\TurnRegistry;
use App\Models\ProviderModel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use Laravel\Ai\Models\ConversationMessage;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class StopTurnTest extends TestCase
{
    use RunsTurns;

    public function test_stop_menyimpan_potongan_jawaban_dan_tetap_menjadi_riwayat(): void
    {
        $this->fakeOpenAiCompatible(['Satu', ' dua', ' tiga']);
        $turn = $this->pendingTurn('Hitung', ProviderModel::factory()->create(['model' => 'model-a']));

        $types = $this->runAndStopAfter('text', $turn);

        $this->assertSame(['started', 'text', 'stopped'], $types);
        $this->get("/c/{$turn->conversationId}")->assertInertia(fn (AssertableInertia $page) => $page
            ->has('messages', 2)
            ->where('messages.0.text', 'Hitung')
            ->where('messages.1.text', 'Satu')
            ->where('messages.1.status', 'stopped')
            ->where('messages.1.model', 'model-a')
            ->where('activeTurn', null));

        $this->events($this->postJson('/turns', [
            'model_id' => $turn->model->id, 'text' => 'Lanjutkan', 'conversation_id' => $turn->conversationId,
        ]));

        Http::assertSent(fn (Request $request) => collect($request['messages'])->where('role', '!=', 'system')->pluck('content')->values()->all()
            === ['Hitung', 'Satu', 'Lanjutkan']);
    }

    public function test_stop_sebelum_ada_teks_hanya_menyimpan_pesan_pengguna(): void
    {
        ChatAgent::fake(['Tidak akan sampai']);
        $turn = $this->pendingTurn('Batal');

        $types = $this->runAndStopAfter('started', $turn);

        $this->assertSame(['started', 'stopped'], $types);
        $this->assertSame(['user'], ConversationMessage::query()->pluck('role')->all());
    }

    public function test_pertanyaan_yang_dihentikan_tidak_menyatu_dengan_pertanyaan_berikutnya(): void
    {
        $this->fakeOpenAiCompatible();
        $turn = $this->pendingTurn('Soal sulit');
        $this->runAndStopAfter('started', $turn);

        $this->events($this->postJson('/turns', [
            'model_id' => $turn->model->id, 'text' => 'Ibu kota Mesir?', 'conversation_id' => $turn->conversationId,
        ]));

        Http::assertSent(fn (Request $request) => collect($request['messages'])->where('role', '!=', 'system')->map(fn ($message) => [$message['role'], $message['content']])->values()->all() === [
            ['user', 'Soal sulit'],
            ['assistant', '(Pesan ini tidak sempat dijawab karena dihentikan atau gagal.)'],
            ['user', 'Ibu kota Mesir?'],
        ]);
    }

    public function test_giliran_yang_sedang_berjalan_terlihat_setelah_halaman_dimuat_ulang(): void
    {
        ChatAgent::fake(['Sebentar ya']);
        $turn = $this->pendingTurn('Tunggu', ProviderModel::factory()->create(['model' => 'model-a']));
        $events = app(SendMessage::class)->handle($turn);
        $turnId = $events->current()['turn_id'];

        $this->get("/c/{$turn->conversationId}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('activeTurn.turn_id', $turnId)
            ->where('activeTurn.text', 'Tunggu')
            ->where('activeTurn.model', 'model-a'));

        $this->post("/turns/{$turnId}/stop")->assertNoContent();

        $this->assertTrue(app(TurnRegistry::class)->stopRequested($turnId));
        $this->get("/c/{$turn->conversationId}")->assertInertia(fn (AssertableInertia $page) => $page->where('activeTurn', null));
    }

    /**
     * @return list<string>
     */
    private function runAndStopAfter(string $type, $turn): array
    {
        $types = [];
        $turnId = null;

        foreach (app(SendMessage::class)->handle($turn) as $event) {
            $types[] = $event['type'];
            $turnId ??= $event['turn_id'];

            if ($event['type'] === $type) {
                $this->post("/turns/{$turnId}/stop")->assertNoContent();
            }
        }

        return $types;
    }
}
