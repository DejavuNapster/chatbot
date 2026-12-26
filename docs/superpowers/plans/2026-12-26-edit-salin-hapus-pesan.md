# Edit, Salin, dan Hapus Pesan (Tahap 11) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Di halaman obrolan, pengguna bisa menyalin pesan dan jawaban, mengedit pesannya lalu mengirimnya lagi, dan menghapus pesan beserta jawabannya.

**Architecture:** `MessageRemover` menghapus satu giliran, atau semua pesan mulai dari sebuah pesan, beserta ringkasan, lampiran, dan usulan yang terkait. Edit adalah penghapusan mulai dari pesan itu, disusul giliran biasa lewat `SendMessage`. Peringatannya disusun di browser dari pesan yang sedang tampil.

**Tech Stack:** Laravel 13, PHP 8.4, SQLite, Inertia 3, Vue 3.5, Tailwind CSS 4, PHPUnit 12, Vitest 5. Tidak ada paket baru.

**Spesifikasi:** `docs/superpowers/specs/2026-12-26-edit-salin-hapus-pesan-design.md`

## Global Constraints

- PHP 8.4, Laravel 13, SQLite, PHPUnit (bukan Pest). Frontend memakai JavaScript biasa, bukan TypeScript.
- Jangan menambah paket, folder dasar, atau migrasi.
- `php` dan `composer` hanya tersedia di PowerShell, tidak di Git Bash. Semua perintah dijalankan dari `D:\HERD\chatbot`.
- Aplikasi pengguna berjalan dari folder yang sama di `http://localhost:8000`. Jendela servernya tidak dimatikan, dan tidak ada pesan pengguna yang dihapus atau diedit untuk pengujian.
- Folder `tmp` berisi tangkapan layar. Jangan di-commit.
- Semua teks untuk pengguna berbahasa Indonesia.
- Tidak ada yang dihapus sebelum semua pemeriksaan lolos.
- Perubahan file dan perintah yang sudah dijalankan tetap tercatat di **Riwayat tindakan**.
- Setiap komponen Vue punya satu elemen akar.
- Setelah mengubah PHP, jalankan `vendor\bin\pint --dirty --format agent`.

Blok bertanda **(baru)** adalah isi lengkap berkas. Blok bertanda **(ubah)** adalah `diff` yang bisa diterapkan dengan `git apply`.

## Hal yang sudah diuji di prototipe

Seluruh kode di rencana ini sudah dijalankan di salinan terpisah, dan tampilannya sudah disetujui pengguna dari tangkapan layar. Temuan yang membentuk kode, jangan dihapus walaupun terlihat berlebihan:

- **Ringkasan yang memuat pesan yang dihapus ikut dihapus.** Kalau tidak, isinya tetap terkirim ke model.
- **Enter kedua tidak mengirim saat ada peringatan.** Pengirimannya harus lewat tombol **Ya, kirim**.
- **Teks yang diedit disimpan di `Chat.vue`.** Pesannya hilang dari layar selama dikirim, jadi komponennya ikut hilang.
- **Jarak antarpesan dirapatkan.** Baris tombol yang tersembunyi tetap memakan tempat.
- **Lampiran dihapus paling akhir.** Filenya tidak bisa kembali kalau langkah lain gagal.

**Batasan yang diketahui:** pesan yang dihapus atau diganti tidak bisa dikembalikan. Clipboard Windows mengubah akhir baris menjadi `\r\n`.

## Struktur File

| File | Tanggung jawab |
|---|---|
| `app/Chat/ConversationActivity.php` | Memeriksa apakah percakapan masih bekerja |
| `app/Chat/MessageRemover.php` | Menghapus sebagian pesan beserta data yang terkait |
| `app/Http/Requests/EditMessageRequest.php` | Pemeriksaan pesan yang diedit |
| `app/Http/Controllers/MessageController.php` | Menghapus satu pesan |
| `resources/js/lib/message.js` | Menghitung yang akan hilang, dan menyusun peringatannya |
| `resources/js/Components/CopyButton.vue`, `MessageEditor.vue` | Tombol salin, dan kotak edit |

---

## Tugas 1: Edit dan hapus di server

**Files:**
- Create: `app/Chat/ConversationActivity.php`, `app/Chat/MessageRemover.php`, `app/Http/Controllers/MessageController.php`, `app/Http/Requests/EditMessageRequest.php`
- Modify: `app/Chat/ConversationRemover.php`, `app/Chat/ProposalStore.php`, `app/Chat/TurnRecorder.php`, `app/Files/PlanStore.php`, `app/Http/Controllers/ChatController.php`, `app/Http/Controllers/TurnController.php`, `app/Http/Requests/SendMessageRequest.php`, `app/Memory/MemoryStore.php`, `app/Models/Upload.php`, `app/Pc/CommandStore.php`, `app/Skills/SkillStore.php`, `routes/web.php`
- Test: `tests/Feature/EditMessageTest.php`

**Interfaces:**
- Consumes: `SendMessage::handle(PendingTurn)`, `UploadStore::deleteMany()`, dan `TurnRegistry::active()`.
- Produces:
  - `ConversationActivity::isBusy(string $conversationId): bool` dan `ConversationActivity::BUSY`
  - `MessageRemover::removeTurn(ConversationMessage $question): void` dan `removeFrom(ConversationMessage $question, Collection $kept): void`
  - `Upload::attachedTo(ConversationMessage $message): Collection`
  - `POST /c/{conversation}/messages/{message}/edit` dengan `model_id`, `effort`, dan `text`, yang mengalirkan kejadian seperti `/turns`
  - `DELETE /c/{conversation}/messages/{message}`, yang kembali ke halaman asal dan mengisi `problem` kalau ditolak

- [ ] **Langkah 1: Tulis tes yang gagal**

**`tests/Feature/EditMessageTest.php`** (baru)

```php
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
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
php artisan test --compact tests/Feature/EditMessageTest.php
```

Hasil: semua 15 tes gagal, karena alamatnya belum ada.

- [ ] **Langkah 3: Menghapus sebagian percakapan**

**`app/Chat/ConversationActivity.php`** (baru)

```php
<?php

namespace App\Chat;

use App\Files\PlanRunner;
use App\Files\PlanStatus;
use App\Models\Command;
use App\Models\FilePlan;
use App\Pc\CommandRunner;
use App\Pc\CommandStatus;

/**
 * Memeriksa apakah sebuah percakapan masih bekerja. Selama itu, isinya tidak boleh dihapus.
 */
class ConversationActivity
{
    public const BUSY = 'Percakapan ini masih bekerja. Tunggu sampai selesai atau hentikan dulu.';

    public function __construct(
        private readonly TurnRegistry $turns,
        private readonly PlanRunner $planRunner,
        private readonly CommandRunner $commandRunner,
    ) {}

    public function isBusy(string $conversationId): bool
    {
        // Yang tertinggal karena aplikasi mati tidak boleh menghalangi selamanya.
        $this->planRunner->recover($conversationId);
        $this->commandRunner->recover($conversationId);

        return $this->turns->active($conversationId) !== null
            || FilePlan::query()->where('conversation_id', $conversationId)->where('status', PlanStatus::Running)->exists()
            || Command::query()->where('conversation_id', $conversationId)->whereIn('status', [CommandStatus::Running, CommandStatus::Stopping])->exists();
    }
}
```

**`app/Chat/ConversationRemover.php`** (ubah)

```diff
diff --git a/app/Chat/ConversationRemover.php b/app/Chat/ConversationRemover.php
index e630d9b..7107a8b 100644
--- a/app/Chat/ConversationRemover.php
+++ b/app/Chat/ConversationRemover.php
@@ -2,14 +2,8 @@
 
 namespace App\Chat;
 
-use App\Files\PlanRunner;
-use App\Files\PlanStatus;
 use App\Memory\MemoryStore;
-use App\Models\Command;
 use App\Models\ConversationSummary;
-use App\Models\FilePlan;
-use App\Pc\CommandRunner;
-use App\Pc\CommandStatus;
 use App\Skills\SkillStore;
 use App\Uploads\UploadStore;
 use Laravel\Ai\Models\Conversation;
@@ -20,9 +14,7 @@
 class ConversationRemover
 {
     public function __construct(
-        private readonly TurnRegistry $turns,
-        private readonly PlanRunner $planRunner,
-        private readonly CommandRunner $commandRunner,
+        private readonly ConversationActivity $activity,
         private readonly MemoryStore $memories,
         private readonly SkillStore $skills,
         private readonly UploadStore $uploads,
@@ -34,7 +26,7 @@ public function __construct(
      */
     public function remove(Conversation $conversation): bool
     {
-        if ($this->isBusy($conversation->id)) {
+        if ($this->activity->isBusy($conversation->id)) {
             return false;
         }
 
@@ -48,15 +40,4 @@ public function remove(Conversation $conversation): bool
 
         return true;
     }
-
-    private function isBusy(string $conversationId): bool
-    {
-        // Yang tertinggal karena aplikasi mati tidak boleh menghalangi selamanya.
-        $this->planRunner->recover($conversationId);
-        $this->commandRunner->recover($conversationId);
-
-        return $this->turns->active($conversationId) !== null
-            || FilePlan::query()->where('conversation_id', $conversationId)->where('status', PlanStatus::Running)->exists()
-            || Command::query()->where('conversation_id', $conversationId)->whereIn('status', [CommandStatus::Running, CommandStatus::Stopping])->exists();
-    }
 }
```

**`app/Chat/MessageRemover.php`** (baru)

```php
<?php

namespace App\Chat;

use App\Memory\MemoryStore;
use App\Models\ConversationSummary;
use App\Models\Upload;
use App\Skills\SkillStore;
use App\Uploads\UploadStore;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Models\ConversationMessage;

/**
 * Menghapus sebagian pesan di sebuah percakapan. Ingatan, skill, dan catatan tindakan di PC tetap ada.
 */
class MessageRemover
{
    public function __construct(
        private readonly MemoryStore $memories,
        private readonly SkillStore $skills,
        private readonly UploadStore $uploads,
        private readonly Proposals $proposals,
    ) {}

    /** Hapus pesan ini dan jawabannya. */
    public function removeTurn(ConversationMessage $question): void
    {
        $messages = $this->startingAt($question);
        $next = $messages->skip(1)->search(fn (ConversationMessage $message): bool => $message->role === 'user');

        $this->remove($next === false ? $messages : $messages->take($next));
    }

    /**
     * Hapus pesan ini dan semua pesan sesudahnya, karena pesannya akan diganti.
     *
     * @param  Collection<int, Upload>  $kept  lampiran yang dibawa ke pesan penggantinya
     */
    public function removeFrom(ConversationMessage $question, Collection $kept): void
    {
        $this->remove($this->startingAt($question), $kept);
    }

    /**
     * @return Collection<int, ConversationMessage>
     */
    private function startingAt(ConversationMessage $question): Collection
    {
        return ConversationMessage::query()
            ->where('conversation_id', $question->conversation_id)
            ->where('id', '>=', $question->id)
            ->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, ConversationMessage>  $messages
     * @param  ?Collection<int, Upload>  $kept
     */
    private function remove(Collection $messages, ?Collection $kept = null): void
    {
        DB::transaction(function () use ($messages, $kept): void {
            // Ringkasan yang memuat pesan ini akan tetap mengirim isinya ke model.
            ConversationSummary::query()
                ->where('conversation_id', $messages->first()->conversation_id)
                ->where('through_message_id', '>=', $messages->first()->id)
                ->delete();

            foreach ($messages->where('role', 'assistant') as $answer) {
                $this->memories->deleteChanges($answer->id);
                $this->skills->deleteDrafts($answer->id);
                $this->proposals->discard($answer->id);
            }

            ConversationMessage::query()->whereKey($messages->modelKeys())->delete();

            // Terakhir, karena filenya tidak bisa kembali kalau langkah lain gagal.
            $this->uploads->deleteMany($messages
                ->flatMap(fn (ConversationMessage $message): array => Upload::attachedTo($message)->modelKeys())
                ->diff($kept?->modelKeys())->values()->all());
        });
    }
}
```

**`app/Chat/ProposalStore.php`** (ubah)

```diff
diff --git a/app/Chat/ProposalStore.php b/app/Chat/ProposalStore.php
index 5bc09fe..ca01f2a 100644
--- a/app/Chat/ProposalStore.php
+++ b/app/Chat/ProposalStore.php
@@ -22,7 +22,7 @@ public function hasUnattached(string $conversationId): bool;
     /** Tampilkan yang berasal dari giliran ini di bawah jawabannya. */
     public function attach(string $conversationId, string $messageId): void;
 
-    /** Jawabannya diganti, dan belum ada yang dikerjakan. */
+    /** Jawabannya diganti atau dihapus. Yang sudah dikerjakan di PC ini tetap tercatat. */
     public function discard(string $messageId): void;
 
     public function deleteForConversation(string $conversationId): void;
```

**`app/Chat/TurnRecorder.php`** (ubah)

```diff
diff --git a/app/Chat/TurnRecorder.php b/app/Chat/TurnRecorder.php
index 33873a5..680a6e2 100644
--- a/app/Chat/TurnRecorder.php
+++ b/app/Chat/TurnRecorder.php
@@ -154,9 +154,7 @@ public function takeBackFailedTurn(string $conversationId): ?array
             return null;
         }
 
-        $paths = array_column($question->attachments ?? [], 'path');
-        $uploads = Upload::query()->whereIn('path', $paths)->get()
-            ->sortBy(fn (Upload $upload) => array_search($upload->path, $paths, true))->values();
+        $uploads = Upload::attachedTo($question);
 
         ConversationMessage::query()->whereKey([$answer->id, $question->id])->delete();
         $this->memories->detach($answer->id);
```

**`app/Files/PlanStore.php`** (ubah)

```diff
diff --git a/app/Files/PlanStore.php b/app/Files/PlanStore.php
index 3795fb5..1dc23aa 100644
--- a/app/Files/PlanStore.php
+++ b/app/Files/PlanStore.php
@@ -10,6 +10,8 @@
 
 class PlanStore implements ProposalStore
 {
+    private const RUN = [PlanStatus::Running, PlanStatus::Applied, PlanStatus::Undone];
+
     public function __construct(private readonly TextBackups $backups) {}
 
     /**
@@ -53,12 +55,12 @@ public function isUndecided(string $messageId): bool
 
     public function hasRun(string $messageId): bool
     {
-        return $this->hasAny($messageId, [PlanStatus::Running, PlanStatus::Applied, PlanStatus::Undone]);
+        return $this->hasAny($messageId, self::RUN);
     }
 
     public function discard(string $messageId): void
     {
-        FilePlan::query()->where('message_id', $messageId)->delete();
+        FilePlan::query()->where('message_id', $messageId)->whereNotIn('status', self::RUN)->delete();
     }
 
     /** Percakapannya dihapus. Filenya tetap seperti sekarang, tetapi tidak bisa diurungkan lagi. */
```

**`app/Memory/MemoryStore.php`** (ubah)

```diff
diff --git a/app/Memory/MemoryStore.php b/app/Memory/MemoryStore.php
index 0de884a..18a52d8 100644
--- a/app/Memory/MemoryStore.php
+++ b/app/Memory/MemoryStore.php
@@ -170,6 +170,12 @@ public function detach(string $messageId): void
         MemoryChange::query()->where('message_id', $messageId)->update(['message_id' => null]);
     }
 
+    /** Jawabannya dihapus: keterangannya ikut hilang, ingatannya tetap ada. */
+    public function deleteChanges(string $messageId): void
+    {
+        MemoryChange::query()->where('message_id', $messageId)->delete();
+    }
+
     /** Percakapannya dihapus: keterangannya ikut hilang, ingatannya tetap ada tanpa tautan asal. */
     public function releaseConversation(string $conversationId): void
     {
```

**`app/Models/Upload.php`** (ubah)

```diff
diff --git a/app/Models/Upload.php b/app/Models/Upload.php
index efb054b..016e6aa 100644
--- a/app/Models/Upload.php
+++ b/app/Models/Upload.php
@@ -3,12 +3,14 @@
 namespace App\Models;
 
 use Database\Factories\UploadFactory;
+use Illuminate\Database\Eloquent\Collection;
 use Illuminate\Database\Eloquent\Concerns\HasUuids;
 use Illuminate\Database\Eloquent\Factories\HasFactory;
 use Illuminate\Database\Eloquent\Model;
 use Laravel\Ai\Files\Document;
 use Laravel\Ai\Files\File;
 use Laravel\Ai\Files\Image;
+use Laravel\Ai\Models\ConversationMessage;
 
 /**
  * @property string $id
@@ -55,6 +57,19 @@ public function toAttachment(): File
         return $file->as($this->original_name);
     }
 
+    /**
+     * Lampiran sebuah pesan yang filenya masih ada, menurut urutannya di pesan itu.
+     *
+     * @return Collection<int, self>
+     */
+    public static function attachedTo(ConversationMessage $message): Collection
+    {
+        $paths = array_column($message->attachments ?? [], 'path');
+
+        return self::query()->whereIn('path', $paths)->get()
+            ->sortBy(fn (self $upload) => array_search($upload->path, $paths, true))->values();
+    }
+
     /**
      * @return array{id: string, name: string, kind: string, is_truncated: bool, url: string}
      */
```

**`app/Pc/CommandStore.php`** (ubah)

```diff
diff --git a/app/Pc/CommandStore.php b/app/Pc/CommandStore.php
index 6f1fdd8..a7f2e07 100644
--- a/app/Pc/CommandStore.php
+++ b/app/Pc/CommandStore.php
@@ -9,6 +9,8 @@
 
 class CommandStore implements ProposalStore
 {
+    private const NOT_RUN = [CommandStatus::Pending, CommandStatus::Declined, CommandStatus::Cancelled];
+
     /**
      * @param  list<CommandRisk>  $risks
      */
@@ -58,7 +60,7 @@ public function isUndecided(string $messageId): bool
 
     public function hasRun(string $messageId): bool
     {
-        return Command::query()->where('message_id', $messageId)->whereNotIn('status', [CommandStatus::Pending, CommandStatus::Declined, CommandStatus::Cancelled])->exists();
+        return Command::query()->where('message_id', $messageId)->whereNotIn('status', self::NOT_RUN)->exists();
     }
 
     public function hasUnattached(string $conversationId): bool
@@ -73,7 +75,7 @@ public function attach(string $conversationId, string $messageId): void
 
     public function discard(string $messageId): void
     {
-        Command::query()->where('message_id', $messageId)->delete();
+        Command::query()->where('message_id', $messageId)->whereIn('status', self::NOT_RUN)->delete();
     }
 
     /** Perintah yang masih berjalan ikut berhenti, karena CommandRunner tidak menemukan catatannya lagi. */
```

**`app/Skills/SkillStore.php`** (ubah)

```diff
diff --git a/app/Skills/SkillStore.php b/app/Skills/SkillStore.php
index 4141977..af760b6 100644
--- a/app/Skills/SkillStore.php
+++ b/app/Skills/SkillStore.php
@@ -102,6 +102,12 @@ public function detach(string $messageId): void
         SkillDraft::query()->where('message_id', $messageId)->update(['message_id' => null]);
     }
 
+    /** Jawabannya dihapus: drafnya ikut hilang, skill yang sudah disimpan tetap ada. */
+    public function deleteDrafts(string $messageId): void
+    {
+        SkillDraft::query()->where('message_id', $messageId)->delete();
+    }
+
     public function hasUnattached(string $conversationId): bool
     {
         return SkillDraft::query()->where('conversation_id', $conversationId)->whereNull('message_id')->exists();
```

- [ ] **Langkah 4: Alamat dan pemeriksaannya**

**`app/Http/Controllers/ChatController.php`** (ubah)

```diff
diff --git a/app/Http/Controllers/ChatController.php b/app/Http/Controllers/ChatController.php
index ffb56b3..c04dd5a 100644
--- a/app/Http/Controllers/ChatController.php
+++ b/app/Http/Controllers/ChatController.php
@@ -2,6 +2,7 @@
 
 namespace App\Http\Controllers;
 
+use App\Chat\ConversationActivity;
 use App\Chat\ConversationPresenter;
 use App\Chat\ConversationRemover;
 use App\Chat\TurnRegistry;
@@ -65,7 +66,7 @@ public function destroy(Conversation $conversation, ConversationRemover $remover
     {
         return $remover->remove($conversation)
             ? to_route('chat.index')
-            : back()->with('problem', 'Percakapan ini masih bekerja. Tunggu sampai selesai atau hentikan dulu.');
+            : back()->with('problem', ConversationActivity::BUSY);
     }
 
     private function page(?Conversation $conversation): Response
```

**`app/Http/Controllers/MessageController.php`** (baru)

```php
<?php

namespace App\Http\Controllers;

use App\Chat\ConversationActivity;
use App\Chat\MessageRemover;
use App\Http\Requests\EditMessageRequest;
use Illuminate\Http\RedirectResponse;
use Laravel\Ai\Models\Conversation;

class MessageController extends Controller
{
    /** Hapus satu pesan pengguna beserta jawabannya. */
    public function destroy(Conversation $conversation, string $message, ConversationActivity $activity, MessageRemover $remover): RedirectResponse
    {
        $question = $conversation->messages()->where('role', 'user')->find($message);

        if ($question === null) {
            return back()->with('problem', EditMessageRequest::MISSING);
        }

        if ($activity->isBusy($conversation->id)) {
            return back()->with('problem', ConversationActivity::BUSY);
        }

        $remover->removeTurn($question);

        return back();
    }
}
```

**`app/Http/Controllers/TurnController.php`** (ubah)

```diff
diff --git a/app/Http/Controllers/TurnController.php b/app/Http/Controllers/TurnController.php
index 68c6064..c8790cc 100644
--- a/app/Http/Controllers/TurnController.php
+++ b/app/Http/Controllers/TurnController.php
@@ -3,11 +3,14 @@
 namespace App\Http\Controllers;
 
 use App\Ai\Effort;
+use App\Chat\ConversationActivity;
+use App\Chat\MessageRemover;
 use App\Chat\PendingTurn;
 use App\Chat\Proposals;
 use App\Chat\SendMessage;
 use App\Chat\TurnRecorder;
 use App\Chat\TurnRegistry;
+use App\Http\Requests\EditMessageRequest;
 use App\Http\Requests\SendMessageRequest;
 use App\Models\ProviderModel;
 use App\Models\Upload;
@@ -36,6 +39,20 @@ public function store(SendMessageRequest $request): StreamedResponse
         return $this->stream(new PendingTurn($request->user(), $conversationId, $text, $request->chosenUploads(), $request->chosenModel(), effort: $request->chosenEffort()));
     }
 
+    /**
+     * Ganti sebuah pesan lama, lalu lanjutkan percakapannya dari sana. Pesan sesudahnya dihapus.
+     */
+    public function edit(EditMessageRequest $request, Conversation $conversation, ConversationActivity $activity, MessageRemover $remover): StreamedResponse
+    {
+        if ($activity->isBusy($conversation->id)) {
+            throw ValidationException::withMessages(['conversation_id' => ConversationActivity::BUSY]);
+        }
+
+        $remover->removeFrom($request->question(), $request->chosenUploads());
+
+        return $this->stream(new PendingTurn($request->user(), $conversation->id, $request->string('text')->toString(), $request->chosenUploads(), $request->chosenModel(), effort: $request->chosenEffort()));
+    }
+
     public function retry(Request $request, Conversation $conversation): StreamedResponse
     {
         $model = ProviderModel::usable()->with('provider')->find($request->integer('model_id'))
```

**`app/Http/Requests/EditMessageRequest.php`** (baru)

```php
<?php

namespace App\Http\Requests;

use App\Models\Upload;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Models\ConversationMessage;

/**
 * Pesan lama yang teksnya diubah. Lampirannya tetap yang semula.
 */
class EditMessageRequest extends SendMessageRequest
{
    public const MISSING = 'Pesan ini sudah tidak ada. Muat ulang halaman.';

    protected const UNREADABLE_IMAGE = 'Model ini tidak bisa membaca gambar. Pilih model lain untuk mengirim ulang pesan ini.';

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return Arr::only(parent::rules(), ['model_id', 'effort', 'text']);
    }

    public function question(): ConversationMessage
    {
        return once(fn () => $this->route('conversation')->messages()->where('role', 'user')->find($this->route('message'))
            ?? throw ValidationException::withMessages(['conversation_id' => self::MISSING]));
    }

    /**
     * @return Collection<int, Upload>
     */
    public function chosenUploads(): Collection
    {
        return once(fn () => Upload::attachedTo($this->question()));
    }

    /** Lampiran yang sudah dihapus pengguna dilewati, seperti saat mengirim ulang. */
    protected function hasLostUploads(): bool
    {
        return false;
    }
}
```

**`app/Http/Requests/SendMessageRequest.php`** (ubah)

```diff
diff --git a/app/Http/Requests/SendMessageRequest.php b/app/Http/Requests/SendMessageRequest.php
index 1435a70..ca04a86 100644
--- a/app/Http/Requests/SendMessageRequest.php
+++ b/app/Http/Requests/SendMessageRequest.php
@@ -13,6 +13,8 @@
 
 class SendMessageRequest extends FormRequest
 {
+    protected const UNREADABLE_IMAGE = 'Model ini tidak bisa membaca gambar. Pilih model lain atau hapus gambarnya.';
+
     /**
      * @return array<string, mixed>
      */
@@ -45,10 +47,10 @@ function (Validator $validator): void {
                     $validator->errors()->add('model_id', 'Model ini tidak tersedia. Pilih model lain.');
                 } elseif ($this->chosenEffort() !== null && ! $this->chosenModel()->accepts($this->chosenEffort())) {
                     $validator->errors()->add('effort', 'Model ini tidak mendukung tingkat effort itu. Pilih tingkat lain.');
-                } elseif ($this->chosenUploads()->count() !== count($this->input('upload_ids', []))) {
+                } elseif ($this->hasLostUploads()) {
                     $validator->errors()->add('upload_ids', 'Ada lampiran yang sudah tidak tersedia. Unggah ulang filenya.');
                 } elseif (! $this->chosenModel()->supports_images && $this->chosenUploads()->contains(fn (Upload $upload) => $upload->isImage())) {
-                    $validator->errors()->add('model_id', 'Model ini tidak bisa membaca gambar. Pilih model lain atau hapus gambarnya.');
+                    $validator->errors()->add('model_id', static::UNREADABLE_IMAGE);
                 } elseif ($problem = SkillCall::problemFor($this->string('text')->toString(), $this->chosenModel())) {
                     $validator->errors()->add('text', $problem);
                 }
@@ -91,4 +93,9 @@ public function chosenUploads(): Collection
             ->orderBy('id')
             ->get());
     }
+
+    protected function hasLostUploads(): bool
+    {
+        return $this->chosenUploads()->count() !== count($this->input('upload_ids', []));
+    }
 }
```

**`routes/web.php`** (ubah)

```diff
diff --git a/routes/web.php b/routes/web.php
index bec1d2b..13e1e75 100644
--- a/routes/web.php
+++ b/routes/web.php
@@ -11,6 +11,7 @@
 use App\Http\Controllers\LoginController;
 use App\Http\Controllers\MemoryChangeController;
 use App\Http\Controllers\MemoryController;
+use App\Http\Controllers\MessageController;
 use App\Http\Controllers\OwnerController;
 use App\Http\Controllers\PanelController;
 use App\Http\Controllers\PanelConversationController;
@@ -39,6 +40,9 @@
     Route::patch('/c/{conversation}', [ChatController::class, 'update'])->name('chat.update');
     Route::delete('/c/{conversation}', [ChatController::class, 'destroy'])->name('chat.destroy');
 
+    Route::post('/c/{conversation}/messages/{message}/edit', [TurnController::class, 'edit'])->name('messages.edit');
+    Route::delete('/c/{conversation}/messages/{message}', [MessageController::class, 'destroy'])->name('messages.destroy');
+
     Route::put('/c/{conversation}/mode', [ChatController::class, 'mode'])->name('chat.mode');
     Route::get('/c/{conversation}/context', [ContextController::class, 'show'])->name('chat.context');
     Route::post('/c/{conversation}/compact', [ContextController::class, 'compact'])->name('chat.compact');
```

- [ ] **Langkah 5: Jalankan tes dan build**

```powershell
vendor\bin\pint --dirty --format agent
php artisan test --compact
npm test
npm run build
```

Hasil: 590 tes PHP lulus, 117 tes JavaScript lulus, dan build berhasil.

- [ ] **Langkah 6: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --no-merges --format=%an)" -c user.email="$(git log -1 --no-merges --format=%ae)" commit -m "feat: edit dan hapus pesan di server" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 2: Tombol di bawah pesan

**Files:**
- Create: `resources/js/Components/CopyButton.vue`, `resources/js/Components/MessageEditor.vue`, `resources/js/lib/message.js`
- Modify: `resources/js/Components/AppIcon.vue`, `resources/js/Components/MessageItem.vue`, `resources/js/Pages/Chat.vue`
- Test: `resources/js/lib/message.test.js`

**Interfaces:**
- Consumes: kedua alamat dari tugas 1, `outcomeOf()` dari `lib/plan.js`, dan `run(url, payload, preview)` dari `useTurn()`.
- Produces:
  - `replacedBy(messages, id): number`, `editWarning(messages, id): string`, dan `deleteWarning(messages, id): string`
  - `CopyButton.vue` (`text`) dan `MessageEditor.vue` (`modelValue`, `warning`, `problem`, `busy`, kejadian `send` dan `cancel`)
  - `MessageItem.vue` dengan `canChange`, `draft`, `editWarning`, `editProblem`, `deleteWarning`, dan kejadian `edit`, `edit-sent`, `edit-cancelled`, `delete`

- [ ] **Langkah 1: Tulis tes yang gagal**

**`resources/js/lib/message.test.js`** (baru)

```js
import { describe, expect, it } from 'vitest';
import { deleteWarning, editWarning } from './message';

const applied = { status: 'applied', items: [{ status: 'done' }] };
const undone = { status: 'undone', items: [{ status: 'undone' }] };

const messages = (...answers) =>
    answers.flatMap((plans, index) => [
        { id: `tanya-${index}`, role: 'user' },
        { id: `jawab-${index}`, role: 'assistant', plans },
    ]);

describe('editWarning', () => {
    it('tidak bertanya kalau hanya jawabannya sendiri yang diganti', () => {
        expect(editWarning(messages([], []), 'tanya-1')).toBe('');
    });

    it('menyebut jumlah jawaban yang akan hilang', () => {
        expect(editWarning(messages([], [], []), 'tanya-1')).toBe('Pesan ini dan semua pesan sesudahnya akan diganti, termasuk 2 jawaban.');
    });

    it('memperingatkan perubahan file yang tidak bisa diurungkan lagi', () => {
        expect(editWarning(messages([applied], []), 'tanya-1')).toBe('');
        expect(editWarning(messages([], [undone]), 'tanya-1')).toBe('');
        expect(editWarning(messages([], [applied]), 'tanya-1')).toBe('Perubahan file dari jawabannya tetap ada, tetapi tidak bisa diurungkan lagi.');
        expect(editWarning(messages([], [applied]), 'tanya-0')).toBe(
            'Pesan ini dan semua pesan sesudahnya akan diganti, termasuk 2 jawaban. Perubahan file dari jawabannya tetap ada, tetapi tidak bisa diurungkan lagi.',
        );
    });
});

describe('deleteWarning', () => {
    it('hanya memeriksa pesan itu dan jawabannya', () => {
        expect(deleteWarning(messages([], [applied]), 'tanya-0')).toBe('Hapus pesan ini dan jawabannya?');
        expect(deleteWarning(messages([applied], []), 'tanya-0')).toBe('Hapus pesan ini dan jawabannya? Perubahan file dari jawabannya tetap ada, tetapi tidak bisa diurungkan lagi.');
    });

    it('tidak menyebut jawaban kalau pesannya belum dijawab', () => {
        expect(deleteWarning([{ id: 'a', role: 'user' }, ...messages([applied])], 'a')).toBe('Hapus pesan ini?');
    });
});
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
npm test
```

Hasil: `message.test.js` gagal dimuat, karena `message.js` belum ada.

- [ ] **Langkah 3: Yang akan hilang**

**`resources/js/lib/message.js`** (baru)

```js
import { outcomeOf } from './plan';

const LOSES_UNDO = 'Perubahan file dari jawabannya tetap ada, tetapi tidak bisa diurungkan lagi.';

/** Pesan ini dan semua pesan sesudahnya. */
const startingAt = (messages, id) => messages.slice(messages.findIndex((message) => message.id === id));

/** Pesan ini dan jawabannya, sampai pesan pengguna berikutnya. */
function turnOf(messages, id) {
    const later = startingAt(messages, id);
    const next = later.findIndex(({ role }, index) => index > 0 && role === 'user');

    return next === -1 ? later : later.slice(0, next);
}

const canUndo = (messages) => messages.some(({ plans }) => plans?.some((plan) => outcomeOf(plan).canUndo));
const answersIn = (messages) => messages.filter(({ role }) => role === 'assistant').length;

/** Jumlah pesan yang diganti kalau pesan ini diedit. */
export const replacedBy = (messages, id) => startingAt(messages, id).length;

/** @returns {string} kosong kalau yang hilang hanya jawaban pesan itu sendiri */
export function editWarning(messages, id) {
    const lost = startingAt(messages, id);
    const answers = answersIn(lost);

    return [answers > 1 && `Pesan ini dan semua pesan sesudahnya akan diganti, termasuk ${answers} jawaban.`, canUndo(lost) && LOSES_UNDO].filter(Boolean).join(' ');
}

export function deleteWarning(messages, id) {
    const lost = turnOf(messages, id);

    return [answersIn(lost) ? 'Hapus pesan ini dan jawabannya?' : 'Hapus pesan ini?', canUndo(lost) && LOSES_UNDO].filter(Boolean).join(' ');
}
```

- [ ] **Langkah 4: Tombol dan kotak edit**

**`resources/js/Components/AppIcon.vue`** (ubah)

```diff
diff --git a/resources/js/Components/AppIcon.vue b/resources/js/Components/AppIcon.vue
index c2ad8bb..fe5ce60 100644
--- a/resources/js/Components/AppIcon.vue
+++ b/resources/js/Components/AppIcon.vue
@@ -11,6 +11,8 @@ const PATHS = {
     close: 'm5 5 10 10M15 5 5 15',
     back: 'M16 10H4.5M9 5l-5 5 5 5',
     logout: 'M8 3.5H5A1.5 1.5 0 0 0 3.5 5v10A1.5 1.5 0 0 0 5 16.5h3M12.5 6.5 16 10l-3.5 3.5M16 10H8',
+    copy: 'M8 7h7.5A1.5 1.5 0 0 1 17 8.5V16a1.5 1.5 0 0 1-1.5 1.5H8A1.5 1.5 0 0 1 6.5 16V8.5A1.5 1.5 0 0 1 8 7ZM3.5 13A1.5 1.5 0 0 1 3 12V4.5A1.5 1.5 0 0 1 4.5 3H12a1.5 1.5 0 0 1 1 .5',
+    check: 'm4 10.5 4 4 8-9',
     edit: 'm12.5 4.5 3 3L7 16l-3.5.5L4 13l8.5-8.5Z',
     trash: 'M3.5 5.5h13M8 5.5v-2h4v2M5.5 5.5l.7 11h7.6l.7-11M8.5 8.5v5M11.5 8.5v5',
     overview: 'M4 16.5V10M8 16.5v-13M12 16.5V7M16 16.5v-4',
```

**`resources/js/Components/CopyButton.vue`** (baru)

```vue
<script setup>
import { onBeforeUnmount, ref } from 'vue';
import AppIcon from './AppIcon.vue';

const props = defineProps({ text: { type: String, required: true } });

const LABELS = { idle: 'Salin', copied: 'Tersalin', failed: 'Gagal menyalin' };
const SHOWN_FOR = 2000;

const state = ref('idle');
let timer = null;

async function copy() {
    try {
        await navigator.clipboard.writeText(props.text);
        state.value = 'copied';
    } catch {
        state.value = 'failed';
    }

    clearTimeout(timer);
    timer = setTimeout(() => (state.value = 'idle'), SHOWN_FOR);
}

onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <button type="button" class="icon-button" aria-label="Salin" :title="LABELS[state]" @click="copy">
        <AppIcon :name="{ idle: 'copy', copied: 'check', failed: 'close' }[state]" class="size-4.5!" />
        <span class="sr-only" role="status">{{ state === 'idle' ? '' : LABELS[state] }}</span>
    </button>
</template>
```

**`resources/js/Components/MessageEditor.vue`** (baru)

```vue
<script setup>
import { computed, onMounted, ref, useTemplateRef } from 'vue';

const text = defineModel({ type: String, required: true });

const props = defineProps({
    /** Yang akan hilang kalau pesan ini dikirim. Kosong kalau tidak perlu ditanyakan. */
    warning: { type: String, required: true },
    problem: { type: String, default: '' },
    /** Benar kalau percakapannya sedang bekerja, jadi belum boleh diubah. */
    busy: { type: Boolean, default: false },
});

const emit = defineEmits(['send', 'cancel']);

const field = useTemplateRef('field');
const isConfirming = ref(false);
const canSend = computed(() => !props.busy && text.value.trim() !== '');

onMounted(() => {
    field.value.focus();
    field.value.setSelectionRange(text.value.length, text.value.length);
});

function send() {
    if (!canSend.value) {
        return;
    }

    if (props.warning && !isConfirming.value) {
        isConfirming.value = true;

        return;
    }

    emit('send');
}

function onKeydown(event) {
    // Enter saat memilih kata di keyboard berprediksi tidak boleh mengirim pesan.
    if (event.key === 'Enter' && !event.isComposing && !event.shiftKey && !event.ctrlKey && !event.altKey && !event.metaKey) {
        event.preventDefault();

        // Enter kedua tidak boleh melewati peringatannya tanpa sengaja.
        if (!isConfirming.value) {
            send();
        }
    }
}
</script>

<template>
    <form class="w-full space-y-3 rounded-2xl bg-stone-200/70 p-3 dark:bg-stone-800" @submit.prevent="send" @keydown.esc.prevent="$emit('cancel')">
        <textarea
            ref="field"
            v-model="text"
            class="field-sizing-content block max-h-80 min-h-11 w-full resize-none rounded-xl border border-stone-300 bg-white px-3 py-2 outline-none focus-visible:border-teal-600 dark:border-stone-600 dark:bg-stone-900"
            rows="1"
            aria-label="Ubah pesan"
            @keydown="onKeydown"
            @input="isConfirming = false"
        />
        <p v-if="problem" class="text-sm text-red-700 dark:text-red-400" role="alert">{{ problem }}</p>
        <p v-if="isConfirming" class="text-sm" role="alert">{{ warning }}</p>
        <div class="flex justify-end gap-2">
            <button type="button" class="button" @click="$emit('cancel')">Batal</button>
            <button class="button button-primary" :disabled="!canSend">{{ isConfirming ? 'Ya, kirim' : 'Kirim' }}</button>
        </div>
    </form>
</template>
```

**`resources/js/Components/MessageItem.vue`** (ubah)

```diff
diff --git a/resources/js/Components/MessageItem.vue b/resources/js/Components/MessageItem.vue
index 0bc9d02..961d232 100644
--- a/resources/js/Components/MessageItem.vue
+++ b/resources/js/Components/MessageItem.vue
@@ -1,11 +1,14 @@
 <script setup>
 import { Link } from '@inertiajs/vue3';
-import { computed } from 'vue';
+import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
 import { toSafeHtml } from '../lib/markdown';
+import AppIcon from './AppIcon.vue';
 import AttachmentList from './AttachmentList.vue';
 import CommandCard from './CommandCard.vue';
+import CopyButton from './CopyButton.vue';
 import FilePlan from './FilePlan.vue';
 import MemoryChanges from './MemoryChanges.vue';
+import MessageEditor from './MessageEditor.vue';
 import SkillDraft from './SkillDraft.vue';
 
 const props = defineProps({
@@ -14,9 +17,29 @@ const props = defineProps({
     canResume: { type: Boolean, default: false },
     /** Benar kalau ada jawaban atau perintah yang sedang berjalan, sehingga usulan lain belum boleh diputuskan. */
     busy: { type: Boolean, default: false },
+    /** Benar kalau pesan ini boleh diedit dan dihapus. */
+    canChange: { type: Boolean, default: false },
+    editWarning: { type: String, default: '' },
+    editProblem: { type: String, default: '' },
+    deleteWarning: { type: String, default: '' },
 });
 
-defineEmits(['retry', 'resume', 'command-started', 'decided', 'plan-undone']);
+/** Teks pengganti yang sedang ditulis, atau null kalau pesan ini tidak sedang diedit. */
+const draft = defineModel('draft', { type: String, default: null });
+
+defineEmits(['retry', 'resume', 'command-started', 'decided', 'plan-undone', 'edit', 'edit-cancelled', 'edit-sent', 'delete']);
+
+// Tombolnya selalu terlihat di layar sentuh, karena di sana tidak ada kursor yang bisa diarahkan.
+const ACTIONS = '-mt-1 flex transition-opacity pointer-fine:opacity-0 pointer-fine:group-focus-within:opacity-100 pointer-fine:group-hover:opacity-100';
+
+const isDeleting = ref(false);
+const editButton = useTemplateRef('editButton');
+const deleteButton = useTemplateRef('deleteButton');
+const keepButton = useTemplateRef('keepButton');
+
+// Pertanyaannya dan kotak editnya menggantikan tombol yang ditekan, jadi fokus keyboard dikembalikan ke sana.
+watch(() => draft.value === null, (isClosed) => isClosed && nextTick(() => editButton.value?.focus()));
+watch(isDeleting, (isOpen) => nextTick(() => (isOpen ? keepButton : deleteButton).value?.focus()));
 
 const MAX_FILES = 8;
 
@@ -31,12 +54,25 @@ const html = computed(() => (props.message.role === 'assistant' ? toSafeHtml(pro
 </script>
 
 <template>
-    <article v-if="message.role === 'user'" class="ml-auto flex max-w-[85%] flex-col items-end gap-2">
+    <article v-if="message.role === 'user'" class="group ml-auto flex max-w-[85%] flex-col items-end gap-2" :class="{ 'w-full': draft !== null }">
         <AttachmentList :attachments="message.attachments" />
-        <p class="rounded-2xl bg-stone-200/70 px-4 py-2.5 break-words whitespace-pre-wrap dark:bg-stone-800">{{ message.text }}</p>
+        <MessageEditor v-if="draft !== null" v-model="draft" :warning="editWarning" :problem="editProblem" :busy="!canChange" @send="$emit('edit-sent')" @cancel="$emit('edit-cancelled')" />
+        <template v-else>
+            <p class="max-w-full rounded-2xl bg-stone-200/70 px-4 py-2.5 break-words whitespace-pre-wrap dark:bg-stone-800">{{ message.text }}</p>
+            <div v-if="isDeleting" class="flex flex-wrap items-center justify-end gap-2 text-sm" @keydown.esc="isDeleting = false">
+                <span role="alert">{{ deleteWarning }}</span>
+                <button type="button" class="button text-red-700 dark:text-red-400" @click="$emit('delete')">Ya, hapus</button>
+                <button ref="keepButton" type="button" class="button" @click="isDeleting = false">Batal</button>
+            </div>
+            <div v-else :class="ACTIONS">
+                <CopyButton :text="message.text" />
+                <button v-if="canChange" ref="editButton" type="button" class="icon-button" aria-label="Edit pesan" title="Edit" @click="$emit('edit')"><AppIcon name="edit" class="size-4.5!" /></button>
+                <button v-if="canChange" ref="deleteButton" type="button" class="icon-button" aria-label="Hapus pesan" title="Hapus" @click="isDeleting = true"><AppIcon name="trash" class="size-4.5!" /></button>
+            </div>
+        </template>
     </article>
 
-    <article v-else class="space-y-2">
+    <article v-else class="group space-y-2">
         <p class="text-xs font-medium text-stone-500 dark:text-stone-400">{{ message.model }}</p>
         <!-- eslint-disable-next-line vue/no-v-html -- sudah disaring oleh toSafeHtml -->
         <div v-if="message.text" class="markdown" v-html="html" />
@@ -63,5 +99,7 @@ const html = computed(() => (props.message.role === 'assistant' ? toSafeHtml(pro
                 <Link v-if="message.needs_settings" href="/settings" class="button">Buka halaman Model</Link>
             </div>
         </div>
+
+        <div v-if="message.text && message.status !== 'answering'" :class="ACTIONS" class="-ml-1.5"><CopyButton :text="message.text" /></div>
     </article>
 </template>
```

**`resources/js/Pages/Chat.vue`** (ubah)

```diff
diff --git a/resources/js/Pages/Chat.vue b/resources/js/Pages/Chat.vue
index 780733c..806cc78 100644
--- a/resources/js/Pages/Chat.vue
+++ b/resources/js/Pages/Chat.vue
@@ -21,6 +21,7 @@ import { useModelChoice } from '../composables/useModelChoice';
 import { TURN_PROPS, useTurn } from '../composables/useTurn';
 import { isRunning } from '../lib/command';
 import { post, put } from '../lib/http';
+import { deleteWarning, editWarning, replacedBy } from '../lib/message';
 import { greeting } from '../lib/panel';
 
 const props = defineProps({
@@ -154,6 +155,31 @@ async function retry() {
         )) ?? '';
 }
 
+/** Pesan yang sedang diedit. Disimpan di sini, karena pesannya hilang dari layar selama penggantinya dikirim. */
+const editing = ref(null);
+const canChange = computed(() => !isBusy.value && !hasRunningPlan.value);
+
+async function sendEdit(message) {
+    const sent = editing.value;
+
+    editing.value = null;
+    followsEnd = true;
+
+    const failure = await run(
+        `/c/${props.conversation.id}/messages/${message.id}/edit`,
+        { ...choice.value, text: sent.text },
+        { question: sent.text, attachments: message.attachments, model: model.value?.name ?? '', replaces: replacedBy(props.messages, message.id) },
+    );
+
+    if (failure) {
+        editing.value = { ...sent, problem: failure };
+    }
+}
+
+function destroyMessage(message) {
+    router.delete(`/c/${props.conversation.id}/messages/${message.id}`, { preserveScroll: true, preserveState: true });
+}
+
 async function compact() {
     problem.value = (await run(`/c/${props.conversation.id}/compact`, choice.value, {})) ?? '';
 }
@@ -266,13 +292,23 @@ watch(
                 </div>
 
                 <div v-show="!isEmpty" ref="scroller" class="relative min-h-0 flex-1 overflow-y-auto" @scroll="onScroll">
-                    <div class="mx-auto max-w-3xl space-y-8 px-4 pt-4 pb-10">
+                    <div class="mx-auto max-w-3xl space-y-4 px-4 pt-4 pb-10">
                         <template v-for="message in shown" :key="message.id">
                             <MessageItem
                                 :message="message"
                                 :can-retry="!isBusy && message.can_retry && model !== null"
                                 :can-resume="!isBusy && message.can_resume"
                                 :busy="isBusy"
+                                :can-change="canChange"
+                                :draft="editing?.id === message.id ? editing.text : null"
+                                :edit-warning="editing?.id === message.id ? editWarning(messages, message.id) : ''"
+                                :edit-problem="editing?.id === message.id ? editing.problem : ''"
+                                :delete-warning="message.role === 'user' ? deleteWarning(messages, message.id) : ''"
+                                @update:draft="editing.text = $event"
+                                @edit="editing = { id: message.id, text: message.text, problem: '' }"
+                                @edit-cancelled="editing = null"
+                                @edit-sent="sendEdit(message)"
+                                @delete="destroyMessage(message)"
                                 @retry="retry"
                                 @resume="resume"
                                 @command-started="isStartingCommand = true"
```

- [ ] **Langkah 5: Jalankan tes dan build**

```powershell
vendor\bin\pint --dirty --format agent
php artisan test --compact
npm test
npm run build
```

Hasil: 590 tes PHP lulus, 122 tes JavaScript lulus, dan build berhasil.

- [ ] **Langkah 6: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --no-merges --format=%an)" -c user.email="$(git log -1 --no-merges --format=%ae)" commit -m "feat: tombol salin, edit, dan hapus di bawah pesan" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 3: Uji langsung dan kriteria selesai

**Files:**
- Modify: hanya kalau uji ini menemukan cacat. Setiap perbaikan diawali tes yang gagal.

**Interfaces:**
- Consumes: seluruh aplikasi.
- Produces: bukti untuk delapan kriteria berhasil di spesifikasi.

Langkah 2 dan 3 memakai database dan port terpisah serta akun tiruan. Matikan hanya program yang dinyalakan untuk uji ini.

- [ ] **Langkah 1: Semua tes otomatis (kriteria 5, 6, dan 8)**

```powershell
php artisan test --compact
npm test
vendor\bin\pint --format agent
npm run build
git status --short
```

Hasil: 590 tes PHP lulus, 122 tes JavaScript lulus, Pint tidak mengubah apa pun, build berhasil, dan `git status` hanya menampilkan `tmp/`.

- [ ] **Langkah 2: Di browser dengan model lokal (kriteria 1, 3, 4, dan 7)**

Salin satu pesan dan satu jawaban bertabel, lalu bandingkan dengan isi databasenya. Hapus pesan di tengah. Edit pesan pertama yang memuat kode rahasia, dan pastikan aplikasi bertanya dulu dan modelnya tidak lagi tahu kodenya. Ulangi dengan keyboard, di lebar 390 piksel, dan di mode terang.

- [ ] **Langkah 3: Dengan model langganan (kriteria 2)**

Kirim satu pesan pendek ke Haiku 5.5 dengan effort Rendah, lalu edit. Jawabannya harus mengikuti teks yang baru. Ini memakai dua pesan dari kuota Claude.

- [ ] **Langkah 4: Aplikasi pengguna**

`http://localhost:8000/login` menjawab, jumlah percakapan dan pesannya sama seperti sebelum pemasangan kecuali yang ditambah pengguna sendiri, dan `storage/logs/laravel.log` tidak punya kesalahan baru dari aplikasi.

- [ ] **Langkah 5: Laporkan**

Tulis hasil setiap kriteria apa adanya. Setelah itu pakai superpowers:finishing-a-development-branch untuk menentukan cara menggabungkan cabang `tahap-11-edit-salin-hapus`.
