<?php

namespace Tests\Feature;

use App\Ai\ChatAgent;
use App\Ai\ProviderDriver;
use App\Models\Provider;
use App\Models\ProviderModel;
use App\Models\Upload;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class SendMessageTest extends TestCase
{
    use RunsTurns;

    public function test_pesan_pertama_membuat_percakapan_dan_jawaban_dikirim_bertahap(): void
    {
        ChatAgent::fake(['Halo, ada yang bisa dibantu?']);
        $model = ProviderModel::factory()->create(['model' => 'qwen']);

        $events = $this->events($this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Selamat pagi']));

        $conversation = Conversation::query()->sole();
        $this->assertSame('Selamat pagi', $conversation->title);
        $this->assertSame('started', $events[0]['type']);
        $this->assertSame($conversation->id, $events[0]['conversation_id']);
        $this->assertGreaterThan(1, collect($events)->where('type', 'text')->count());
        $this->assertSame('Halo, ada yang bisa dibantu?', collect($events)->where('type', 'text')->pluck('delta')->join(''));
        $this->assertSame(['type' => 'done'], end($events));

        $this->get("/c/{$conversation->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Chat', false)
            ->has('messages', 2)
            ->where('messages.0.text', 'Selamat pagi')
            ->where('messages.1.text', 'Halo, ada yang bisa dibantu?')
            ->where('messages.1.model', 'qwen')
            ->where('messages.1.status', 'completed')
            ->where('activeTurn', null)
            ->where('selectedModelId', $model->id));
    }

    public function test_judul_dipotong_60_karakter_tanpa_memanggil_ai(): void
    {
        ChatAgent::fake(['Baik.']);
        $model = ProviderModel::factory()->create();

        $this->events($this->postJson('/turns', ['model_id' => $model->id, 'text' => str_repeat('a', 80)]));

        $this->assertSame(str_repeat('a', 60).'…', Conversation::query()->sole()->title);
        ChatAgent::assertPromptedTimes(1);
    }

    public function test_halaman_terus_menerima_tanda_selama_model_berpikir(): void
    {
        $this->fakeOpenAiCompatible(['Jakarta'], thoughts: ['Ibu kota', ' Indonesia', ' adalah']);
        $model = ProviderModel::factory()->create();

        $events = $this->events($this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Ibu kota Indonesia?']));

        // Tanpa tanda berulang, nginx memutus aliran setelah 60 detik tanpa data.
        $this->assertCount(3, array_filter($events, fn (array $event): bool => $event['type'] === 'thinking'));
        $this->assertSame('Jakarta', ConversationMessage::query()->where('role', 'assistant')->sole()->content);
    }

    public function test_model_lain_mengetahui_isi_obrolan_sebelumnya(): void
    {
        $this->fakeOpenAiCompatible(['Salam', ' kenal']);
        $pertama = ProviderModel::factory()->create(['model' => 'model-a']);
        $kedua = ProviderModel::factory()->create(['model' => 'model-b']);

        $events = $this->events($this->postJson('/turns', ['model_id' => $pertama->id, 'text' => 'Nama saya Budi']));
        $this->events($this->postJson('/turns', [
            'model_id' => $kedua->id, 'text' => 'Siapa nama saya?', 'conversation_id' => $events[0]['conversation_id'],
        ]));

        Http::assertSent(fn (Request $request) => $request['model'] === 'model-b'
            && $request->url() === 'http://localhost:1234/v1/chat/completions'
            && collect($request['messages'])->where('role', '!=', 'system')->map(fn ($message) => [$message['role'], Str::before($message['content'], "\n\n(Catatan aplikasi: Penulis jawaban")])->values()->all() === [
                ['user', 'Nama saya Budi'], ['assistant', 'Salam kenal'], ['user', 'Siapa nama saya?'],
            ]);
        $this->assertSame(['model-a', 'model-b'], ConversationMessage::query()->where('role', 'assistant')->orderBy('id')->get()->pluck('meta.model')->all());
    }

    public function test_model_diberi_tahu_namanya_sendiri_setelah_diganti(): void
    {
        $this->fakeOpenAiCompatible(['Saya model-a.']);
        $pertama = ProviderModel::factory()->create(['model' => 'model-a']);
        $kedua = ProviderModel::factory()->create(['model' => 'model-b']);

        $events = $this->events($this->postJson('/turns', ['model_id' => $pertama->id, 'text' => 'Kamu model apa?']));
        $this->events($this->postJson('/turns', [
            'model_id' => $kedua->id, 'text' => 'Kamu model apa?', 'conversation_id' => $events[0]['conversation_id'],
        ]));

        // Tanpa ini, model kedua meniru nama model pertama yang terbaca di riwayat.
        Http::assertSent(fn (Request $request) => $request['model'] === 'model-b'
            && str_contains($request['messages'][0]['content'], 'Kamu sedang dijalankan oleh model model-b.')
            && ! str_contains($request['messages'][0]['content'], 'model-a'));
    }

    public function test_model_diberi_tahu_siapa_yang_menulis_jawaban_sebelumnya(): void
    {
        $this->fakeOpenAiCompatible(['Saya model-a.']);
        $pertama = ProviderModel::factory()->create(['model' => 'model-a']);
        $kedua = ProviderModel::factory()->create(['model' => 'model-b', 'supports_tools' => false]);
        $percakapan = [];

        foreach ([[$pertama, 'Satu'], [$pertama, 'Dua'], [$kedua, 'Tiga'], [$kedua, 'Empat']] as [$model, $text]) {
            $events = $this->events($this->postJson('/turns', ['model_id' => $model->id, 'text' => $text, ...$percakapan]));
            $percakapan = ['conversation_id' => $events[0]['conversation_id']];
        }

        $questions = $this->sent()->map(fn (Request $request): string => collect($request['messages'])->last()['content'])->values()->all();

        // Selama modelnya belum pernah diganti, tidak ada catatan yang ditambahkan.
        $this->assertStringNotContainsString('Penulis jawaban', $questions[1]);
        $this->assertStringContainsString('Penulis jawaban di percakapan ini: jawaban ke-1 sampai ke-2 oleh model-a. Jawaban berikutnya ditulis olehmu, model-b.', $questions[2]);
        $this->assertStringContainsString('jawaban ke-1 sampai ke-2 oleh model-a, jawaban ke-3 oleh model-b. Jawaban berikutnya ditulis olehmu, model-b.', $questions[3]);
        $this->assertSame(['Satu', 'Dua', 'Tiga', 'Empat'], ConversationMessage::query()->where('role', 'user')->orderBy('id')->pluck('content')->all());
    }

    public function test_model_tidak_menebak_bahasa_dari_pesan_terakhir(): void
    {
        $this->fakeOpenAiCompatible();

        $this->send('fix this error: Connection refused');

        // Pesan pendek yang penuh istilah Inggris dulu membuat Gemini menjawab seluruhnya dalam bahasa Inggris.
        $this->assertStringContainsString('Selalu berpikir dan menjawab dalam bahasa Indonesia', $this->sentInstructions()[0]);
        $this->assertStringNotContainsString('bahasa yang dipakai pengguna', $this->sentInstructions()[0]);
    }

    public function test_model_diberi_tahu_tanggal_menurut_zona_waktu_aplikasi(): void
    {
        $this->fakeOpenAiCompatible();
        $this->travelTo(Carbon::parse('2026-12-24 23:14:00', 'UTC')->setTimezone(config('app.timezone')));

        $this->events($this->postJson('/turns', ['model_id' => ProviderModel::factory()->create()->id, 'text' => 'Tanggal berapa?']));

        Http::assertSent(fn (Request $request) => str_contains($request['messages'][0]['content'], 'Tanggal hari ini: 2026-12-25.'));
    }

    public function test_teks_dokumen_disisipkan_untuk_model_tetapi_tidak_di_riwayat(): void
    {
        $this->fakeOpenAiCompatible();
        $model = ProviderModel::factory()->create();
        $upload = Upload::factory()->create(['original_name' => 'gardu.txt', 'extracted_text' => 'Trafo 3 perlu dicek.']);

        $this->events($this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Ringkas', 'upload_ids' => [$upload->id]]));

        Http::assertSent(fn (Request $request) => collect($request['messages'])->last()['content']
            === "[Dokumen: gardu.txt]\nTrafo 3 perlu dicek.\n[Akhir dokumen]\n\nRingkas");

        $conversation = Conversation::query()->sole();
        $this->assertSame($conversation->id, $upload->refresh()->conversation_id);
        $this->get("/c/{$conversation->id}")->assertInertia(fn (AssertableInertia $page) => $page
            ->where('messages.0.text', 'Ringkas')
            ->where('messages.0.attachments.0.name', 'gardu.txt'));
    }

    public function test_openai_tidak_diminta_menyimpan_jawaban(): void
    {
        Http::fake(['api.openai.com/*' => Http::response('', 500)]);
        $model = ProviderModel::factory()->for(Provider::factory()->cloud(ProviderDriver::OpenAi))->create();

        $this->events($this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Halo']));

        Http::assertSent(fn (Request $request) => $request['store'] === false);
    }

    public function test_gambar_ditolak_kalau_model_tidak_mendukung(): void
    {
        $model = ProviderModel::factory()->create();
        $gambar = Upload::factory()->image()->create();

        $this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Apa ini?', 'upload_ids' => [$gambar->id]])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Model ini tidak bisa membaca gambar. Pilih model lain atau hapus gambarnya.');

        $this->assertDatabaseEmpty('agent_conversations');
    }

    public function test_model_nonaktif_dan_lampiran_yang_sudah_terpakai_ditolak(): void
    {
        $nonaktif = ProviderModel::factory()->create(['is_enabled' => false]);
        $aktif = ProviderModel::factory()->create();
        $terpakai = Upload::factory()->create(['conversation_id' => 'percakapan-lain']);

        $this->postJson('/turns', ['model_id' => $nonaktif->id, 'text' => 'Halo'])->assertJsonValidationErrors('model_id');
        $this->postJson('/turns', ['model_id' => $aktif->id, 'text' => 'Halo', 'upload_ids' => [$terpakai->id]])->assertJsonValidationErrors('upload_ids');
    }
}
