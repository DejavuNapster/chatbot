<?php

namespace Tests\Feature;

use App\Chat\TurnContext;
use App\Chat\TurnRecorder;
use App\Chat\TurnRegistry;
use App\Files\PlanStatus;
use App\Models\Command;
use App\Models\ConversationSummary;
use App\Models\FilePlan;
use App\Models\Memory;
use App\Models\MemoryChange;
use App\Models\ProviderModel;
use App\Models\Skill;
use App\Models\SkillDraft;
use App\Models\Upload;
use App\Pc\CommandStatus;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\MakesCommands;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class EditMessageTest extends TestCase
{
    use MakesCommands;
    use RunsTurns;

    private ProviderModel $model;

    protected function setUp(): void
    {
        parent::setUp();

        $this->model = ProviderModel::factory()->create();
        Storage::fake(Upload::DISK);
    }

    public function test_menghapus_pesan_di_tengah_hanya_menghilangkan_pesan_itu_dan_jawabannya(): void
    {
        $percakapan = $this->conversation(['Satu', 'Dua', 'Tiga']);
        $sebelum = Conversation::query()->sole()->updated_at;
        $this->travel(5)->minutes();

        $this->from("/c/{$percakapan}")->delete($this->address('Dua'))->assertRedirect("/c/{$percakapan}")->assertSessionMissing('problem');

        $this->assertSame(['Satu', 'Jawaban Satu', 'Tiga', 'Jawaban Tiga'], $this->texts());
        $this->assertTrue($sebelum->equalTo(Conversation::query()->sole()->updated_at));

        $this->fakeSteps(['Baik.']);
        $this->send('Empat', ['conversation_id' => $percakapan], $this->model);
        $this->assertSame(['Satu', 'Jawaban Satu', 'Tiga', 'Jawaban Tiga', 'Empat'], $this->sentTexts());
    }

    public function test_percakapan_yang_pesannya_habis_tetap_bisa_dilanjutkan(): void
    {
        $percakapan = $this->conversation(['Satu']);

        $this->delete($this->address('Satu'));

        $this->get("/c/{$percakapan}")->assertInertia(fn (AssertableInertia $page) => $page->has('messages', 0)->where('conversation.id', $percakapan));
        $this->fakeSteps(['Baik.']);
        $this->send('Dua', ['conversation_id' => $percakapan], $this->model);
        $this->assertSame(['Dua', 'Baik.'], $this->texts());
    }

    public function test_pesan_yang_diedit_menggantikan_semua_pesan_sesudahnya(): void
    {
        $percakapan = $this->conversation(['Satu', 'Dua', 'Tiga']);
        $lain = ProviderModel::factory()->for($this->model->provider)->create(['model' => 'model-lain']);
        $this->fakeSteps(['Jawaban baru']);

        $events = $this->events($this->edit('Dua', 'Dua yang benar', ['model_id' => $lain->id]));

        $this->assertSame(['started', 'done'], [$events[0]['type'], end($events)['type']]);
        $this->assertSame($percakapan, $events[0]['conversation_id']);
        $this->assertSame(['Satu', 'Jawaban Satu', 'Dua yang benar', 'Jawaban baru'], $this->texts());
        $this->assertSame(['Satu', 'Jawaban Satu', 'Dua yang benar'], $this->sentTexts());
        $this->assertSame('model-lain', $this->sent()->last()['model']);
        $this->assertSame('Satu', Conversation::query()->sole()->title);
    }

    public function test_lampiran_dibawa_ke_pesan_yang_diedit_dan_yang_lain_dihapus(): void
    {
        $percakapan = $this->conversation(['Satu']);
        [$dibawa, $dibuang] = [$this->upload('Isi yang dibawa'), $this->upload('Isi yang dibuang')];
        $this->answered($percakapan, 'Dua', [$dibawa]);
        $this->answered($percakapan, 'Tiga', [$dibuang]);
        $this->fakeSteps(['Baik.']);

        $this->events($this->edit('Dua', 'Dua baru'));

        $this->assertStringContainsString('Isi yang dibawa', json_encode($this->sent()->last()['messages']));
        $this->assertSame([$dibawa->id], Upload::query()->pluck('id')->all());
        Storage::disk(Upload::DISK)->assertExists($dibawa->path)->assertMissing($dibuang->path);
        $this->get("/c/{$percakapan}")->assertInertia(fn (AssertableInertia $page) => $page->where('messages.2.attachments.0.id', $dibawa->id));

        $this->delete($this->address('Dua baru'));
        $this->assertDatabaseEmpty('uploads');
        Storage::disk(Upload::DISK)->assertMissing($dibawa->path);
    }

    public function test_ringkasan_yang_memuat_pesan_itu_ikut_dihapus(): void
    {
        $percakapan = $this->conversation(['Satu', 'Dua', 'Tiga']);
        $this->summary($percakapan, 'Jawaban Satu', 'Ringkasan awal');
        $this->summary($percakapan, 'Jawaban Dua', 'Ringkasan yang memuat rahasia');

        $this->delete($this->address('Dua'));

        $this->assertSame(['Ringkasan awal'], ConversationSummary::query()->pluck('text')->all());
        $this->fakeSteps(['Baik.']);
        $this->send('Empat', ['conversation_id' => $percakapan], $this->model);
        $this->assertStringNotContainsString('rahasia', json_encode($this->sent()->last()['messages']));
    }

    public function test_tindakan_yang_sudah_dijalankan_tetap_tercatat(): void
    {
        $percakapan = $this->conversation(['Satu', 'Dua']);
        $jawaban = $this->message('Jawaban Satu')->id;
        $lain = $this->message('Jawaban Dua')->id;
        $rencana = fn (PlanStatus $status, string $pesan): FilePlan => FilePlan::query()->create([
            'conversation_id' => $percakapan, 'message_id' => $pesan, 'tool_call_id' => 'x', 'tool' => 'ajukan_perubahan', 'arguments' => [], 'is_local' => true, 'status' => $status,
        ]);
        $perintah = fn (CommandStatus $status): Command => $this->command('Get-Date', ['conversation_id' => $percakapan, 'message_id' => $jawaban, 'status' => $status]);
        $tetap = [$rencana(PlanStatus::Applied, $jawaban), $rencana(PlanStatus::Undone, $jawaban), $rencana(PlanStatus::Pending, $lain), $perintah(CommandStatus::Finished)];
        $hilang = [$rencana(PlanStatus::Pending, $jawaban), $rencana(PlanStatus::Declined, $jawaban), $perintah(CommandStatus::Pending), $perintah(CommandStatus::Cancelled)];

        $this->delete($this->address('Satu'));

        array_map($this->assertModelExists(...), $tetap);
        array_map($this->assertModelMissing(...), $hilang);
        $this->get('/panel/history')->assertInertia(fn (AssertableInertia $page) => $page->has('actions.data', 4));
    }

    public function test_ingatan_dan_skill_yang_tersimpan_tetap_ada(): void
    {
        $percakapan = $this->conversation(['Satu']);
        $jawaban = $this->message('Jawaban Satu')->id;
        $ingatan = Memory::factory()->create();
        $skill = Skill::factory()->create();
        MemoryChange::query()->create(['conversation_id' => $percakapan, 'message_id' => $jawaban, 'memory_id' => $ingatan->id, 'action' => 'save', 'status' => 'applied', 'text' => 'x']);
        SkillDraft::query()->create(['conversation_id' => $percakapan, 'message_id' => $jawaban, 'skill_id' => $skill->id, 'name' => 'x', 'when_to_use' => 'x', 'steps' => 'x', 'local_only' => false, 'read' => [], 'status' => 'saved']);

        $this->delete($this->address('Satu'));

        $this->assertModelExists($ingatan);
        $this->assertModelExists($skill);
        $this->assertDatabaseEmpty('memory_changes');
        $this->assertDatabaseEmpty('skill_drafts');
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    #[TestWith([['text' => ' '], 'text', 'Tulis pesan terlebih dahulu.'])]
    #[TestWith([['model_id' => 999], 'model_id', 'Model ini tidak tersedia. Pilih model lain.'])]
    #[TestWith([['effort' => 'max'], 'effort', 'Model ini tidak mendukung tingkat effort itu. Pilih tingkat lain.'])]
    #[TestWith([[], 'model_id', 'Model ini tidak bisa membaca gambar. Pilih model lain untuk mengirim ulang pesan ini.'])]
    public function test_edit_yang_ditolak_tidak_menghapus_apa_pun(array $payload, string $field, string $message): void
    {
        $percakapan = $this->conversation(['Satu']);
        $this->answered($percakapan, 'Dua', [Upload::factory()->image()->create()]);
        $sebelum = $this->texts();

        $this->edit('Dua', 'Dua baru', $payload)->assertJsonValidationErrors([$field => $message]);

        $this->assertSame($sebelum, $this->texts());
        $this->assertDatabaseCount('uploads', 1);
    }

    public function test_skill_khusus_lokal_tidak_dikirim_ke_model_online(): void
    {
        $this->conversation(['Satu']);
        Skill::factory()->create(['name' => 'Rahasia', 'local_only' => true]);

        $this->edit('Satu', '/Rahasia', ['model_id' => $this->onlineModel()->id])->assertJsonValidationErrors('text');

        $this->assertSame(['Satu', 'Jawaban Satu'], $this->texts());
    }

    public function test_percakapan_yang_masih_bekerja_tidak_berubah(): void
    {
        $this->conversation(['Satu']);
        $this->partialMock(TurnRegistry::class)->shouldReceive('active')->andReturn(['id' => 'giliran']);
        $pesan = 'Percakapan ini masih bekerja. Tunggu sampai selesai atau hentikan dulu.';

        $this->delete($this->address('Satu'))->assertSessionHas('problem', $pesan);
        $this->edit('Satu', 'Baru')->assertJsonValidationErrors(['conversation_id' => $pesan]);

        $this->assertSame(['Satu', 'Jawaban Satu'], $this->texts());
    }

    public function test_hanya_pesan_pengguna_di_percakapan_itu_yang_diterima(): void
    {
        $percakapan = $this->conversation(['Satu']);
        $lain = $this->pendingTurn('Lain')->conversationId;
        $pesan = 'Pesan ini sudah tidak ada. Muat ulang halaman.';

        foreach (["/c/{$percakapan}/messages/{$this->message('Jawaban Satu')->id}", "/c/{$lain}/messages/{$this->message('Satu')->id}", "/c/{$percakapan}/messages/tidak-ada"] as $alamat) {
            $this->delete($alamat)->assertSessionHas('problem', $pesan);
            $this->postJson("{$alamat}/edit", ['model_id' => $this->model->id, 'text' => 'Baru'])->assertJsonValidationErrors(['conversation_id' => $pesan]);
        }

        $this->assertSame(['Satu', 'Jawaban Satu'], $this->texts());
    }

    public function test_pesan_yang_gagal_dijawab_setelah_diedit_tidak_hilang(): void
    {
        $percakapan = $this->conversation(['Satu', 'Dua']);
        $this->fakeSteps([]);

        $events = $this->events($this->edit('Satu', 'Satu baru'));

        $this->assertSame('failed', end($events)['type']);
        $this->get("/c/{$percakapan}")->assertInertia(fn (AssertableInertia $page) => $page
            ->has('messages', 2)->where('messages.0.text', 'Satu baru')->where('messages.1.can_retry', true));
    }

    /**
     * Percakapan yang setiap pesannya sudah dijawab "Jawaban …".
     *
     * @param  list<string>  $questions
     */
    private function conversation(array $questions): string
    {
        $id = $this->pendingTurn($questions[0], $this->model)->conversationId;

        foreach ($questions as $question) {
            $this->answered($id, $question);
        }

        return $id;
    }

    /**
     * @param  list<Upload>  $uploads
     */
    private function answered(string $conversationId, string $question, array $uploads = []): void
    {
        $turn = $this->pendingTurn($question, $this->model, $conversationId, $uploads);
        Upload::query()->whereKey($turn->uploads->pluck('id'))->update(['conversation_id' => $conversationId]);

        app(TurnRecorder::class)->recordAnswered($turn, "Jawaban {$question}", [], false, TurnContext::for($turn));
    }

    private function upload(string $text): Upload
    {
        $upload = Upload::factory()->create(['extracted_text' => $text]);
        Storage::disk(Upload::DISK)->put($upload->path, $text);

        return $upload;
    }

    private function summary(string $conversationId, string $through, string $text): void
    {
        ConversationSummary::query()->create([
            'conversation_id' => $conversationId, 'through_message_id' => $this->message($through)->id, 'model' => 'x', 'is_local' => true, 'text' => $text, 'tokens_before' => 2, 'tokens_after' => 1,
        ]);
    }

    private function message(string $text): ConversationMessage
    {
        return ConversationMessage::query()->where('content', $text)->sole();
    }

    private function address(string $text): string
    {
        $message = $this->message($text);

        return "/c/{$message->conversation_id}/messages/{$message->id}";
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function edit(string $text, string $replacement, array $payload = []): TestResponse
    {
        return $this->postJson("{$this->address($text)}/edit", ['model_id' => $this->model->id, 'text' => $replacement, ...$payload]);
    }

    /**
     * @return list<string>
     */
    private function texts(): array
    {
        return ConversationMessage::query()->orderBy('id')->pluck('content')->all();
    }

    /**
     * @return list<string> isi percakapan di permintaan terakhir, tanpa petunjuk dan catatan aplikasi
     */
    private function sentTexts(): array
    {
        return collect($this->sent()->last()['messages'])->skip(1)->pluck('content')
            ->map(fn (string $text): string => Str::before($text, "\n\n(Catatan aplikasi"))->values()->all();
    }
}
