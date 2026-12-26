# Tingkat Berpikir dan Isi Pikiran (Tahap 12) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Pengguna bisa memilih seberapa lama model lokal berpikir, dan membaca apa yang dipikirkan model sebelum menjawab.

**Architecture:** Model lokal yang hanya bisa berpikir atau tidak ditawari lima tingkat, yang dikirim sebagai batas token. `Thinking` mengumpulkan isi dan lama berpikir selama satu giliran, mengalirkannya ke halaman, lalu disimpan di `meta` jawabannya. `ThoughtBlock.vue` menampilkannya sebagai satu baris yang bisa dibuka di atas jawaban.

**Tech Stack:** Laravel 13, PHP 8.4, SQLite, `laravel/ai` 1.7, Inertia 3, Vue 3.5, Tailwind CSS 4, PHPUnit 12, Vitest 5. Tidak ada paket baru.

**Spesifikasi:** `docs/superpowers/specs/2026-12-26-tingkat-berpikir-design.md`

## Global Constraints

- PHP 8.4, Laravel 13, SQLite, PHPUnit (bukan Pest). Frontend memakai JavaScript biasa, bukan TypeScript.
- Jangan menambah paket, folder dasar, atau kolom.
- `php` dan `composer` hanya tersedia di PowerShell, tidak di Git Bash. Semua perintah dijalankan dari `D:\HERD\chatbot`.
- Aplikasi pengguna berjalan dari folder yang sama di `http://localhost:8000`. Jendela servernya tidak dimatikan, dan tidak ada yang disimpan atau dihapus lewat aplikasinya.
- Database pengguna disalin sebelum migrasi.
- LM Studio di port 9887 adalah program pengguna. Jangan dimatikan.
- Folder `tmp` berisi tangkapan layar. Jangan di-commit.
- Semua teks untuk pengguna berbahasa Indonesia.
- Batas berpikir: Rendah 512, Sedang 2.048, Tinggi 8.192 token setiap langkah. Maks tanpa batas.
- Isi pikiran tidak dikirim lagi ke model mana pun, tidak diringkas, tidak dicari, dan tidak ikut disalin.
- Setiap komponen Vue punya satu elemen akar.
- Setelah mengubah PHP, jalankan `vendor\bin\pint --dirty --format agent`.

Blok bertanda **(baru)** adalah isi lengkap berkas. Blok bertanda **(ubah)** adalah `diff` yang bisa diterapkan dengan `git apply`.

## Hal yang sudah diuji di prototipe

Seluruh kode di rencana ini sudah dijalankan di salinan terpisah, dan tampilannya sudah disetujui pengguna dari tangkapan layar. Temuan yang membentuk kode, jangan dihapus walaupun terlihat berlebihan:

- **Tingkatnya dikirim sebagai `thinking_budget_tokens`.** Model Qwen mengabaikan `reasoning_effort` dengan nilai `low`, `medium`, dan `high`.
- **`/v1/models` LM Studio hanya menyebut model yang sedang dimuat.** Tanpa penggabungan di `ModelCatalog::describe()`, pilihan berpikir model lain terhapus.
- **Migrasi dijalankan setelah kodenya terpasang.** Dengan kode lama, keterangannya diambil ulang lalu terhapus lagi.
- **Kejadian `thinking` tetap dikirim walaupun isinya kosong.** Nginx memutus aliran yang diam selama 60 detik.
- **Giliran yang dihentikan sebelum ada teks tetap disimpan** kalau modelnya sudah berpikir.
- **`min-w-0` dan huruf kecil di `ModelPicker.vue`** membuat tombol **Maks** tidak terpotong di layar ponsel.

**Batasan yang diketahui:** `thinking_budget_tokens` tidak ditemukan di dokumentasi LM Studio. Kalau versi mendatang mengabaikannya, model berpikir tanpa batas seperti sebelumnya. Antigravity tidak mengirim isi pikiran Gemini.

## Struktur File

| File | Tanggung jawab |
|---|---|
| `app/Ai/Effort.php` | Menerjemahkan tingkat ke isian permintaan |
| `app/Models/ProviderModel.php` | Tingkat yang bisa dipilih untuk satu model |
| `app/Chat/Thinking.php` | Isi dan lama berpikir selama satu giliran |
| `resources/js/lib/thought.js` | Tulisan di baris pikiran |
| `resources/js/Components/ThoughtBlock.vue` | Baris yang bisa dibuka |

---

## Tugas 1: Tingkat berpikir di server

**Files:**
- Create: `database/migrations/2026_12_26_000013_refresh_local_model_details.php`
- Modify: `app/Ai/ChatAgent.php`, `app/Ai/Effort.php`, `app/Ai/ModelCatalog.php`, `app/Ai/SummaryAgent.php`, `app/Http/Controllers/ChatController.php`, `app/Models/ProviderModel.php`, `config/chat.php`
- Test: `tests/Feature/EffortTest.php`

**Interfaces:**
- Consumes: `LmStudio::models(Provider)` dan `ModelCatalog::describe()`.
- Produces:
  - `ProviderModel::choices(): list<Effort>`, `onlyTogglesThinking(): bool`, dan `accepts(Effort): bool` yang mengikuti `choices()`
  - `Effort::requestOptions(ProviderModel $model): array`
  - `config('chat.thinking_tokens')` dengan kunci `low`, `medium`, dan `high`
  - Halaman obrolan menerima `choices()` di `models.*.efforts`

- [ ] **Langkah 1: Tulis tes yang gagal**

**`tests/Feature/EffortTest.php`** (ubah)

```diff
diff --git a/tests/Feature/EffortTest.php b/tests/Feature/EffortTest.php
index ed9a341..fe7b06f 100644
--- a/tests/Feature/EffortTest.php
+++ b/tests/Feature/EffortTest.php
@@ -71,6 +71,7 @@ public function test_keterangan_lm_studio_diambil_dari_alamat_khususnya(): void
         $berpikir = ProviderModel::query()->where('model', 'berpikir')->sole();
         $this->assertSame([Effort::Off, Effort::On], $berpikir->efforts->all());
         $this->assertSame(42752, $berpikir->context_window);
+        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('models.0.efforts', ['off', 'low', 'medium', 'high', 'max']));
         // Belum dimuat, jadi ukurannya belum pasti.
         $this->assertNull(ProviderModel::query()->where('model', 'biasa')->sole()->context_window);
     }
@@ -109,17 +110,52 @@ public function test_penyedia_yang_mati_tidak_mengganggu_halaman_obrolan(): void
         $this->assertNull($model->refresh()->details_at);
     }
 
-    public function test_effort_dikirim_ke_lm_studio(): void
+    public function test_model_yang_belum_dimuat_lm_studio_tetap_punya_keterangan(): void
+    {
+        $this->useLmStudio();
+        $provider = Provider::factory()->create();
+        $model = ProviderModel::factory()->for($provider)->create(['model' => 'belum-dimuat']);
+        $gone = ProviderModel::factory()->for($provider)->create(['model' => 'tidak-disebut', 'efforts' => [Effort::Low]]);
+        Http::fake([
+            'localhost:1234/v1/models' => Http::response(['data' => [['id' => 'dimuat']]]),
+            'localhost:1234/api/v1/models' => Http::response(['models' => [
+                ['key' => 'belum-dimuat', 'loaded_instances' => [], 'capabilities' => ['reasoning' => ['allowed_options' => ['off', 'on']]]],
+            ]]),
+        ]);
+
+        $this->post("/settings/providers/{$provider->id}/describe")->assertNoContent();
+
+        $this->assertTrue($model->refresh()->accepts(Effort::High));
+        $this->assertSame([Effort::Low], $gone->refresh()->efforts->all());
+        $this->assertDatabaseCount('provider_models', 2);
+    }
+
+    public function test_tingkat_berpikir_dikirim_ke_lm_studio_sebagai_batas_token(): void
     {
         $model = ProviderModel::factory()->create(['efforts' => [Effort::Off, Effort::On]]);
-        $this->fakeSteps(['Satu.', 'Dua.', 'Tiga.']);
+        $this->fakeSteps(['Satu.', 'Dua.', 'Tiga.', 'Empat.', 'Lima.', 'Enam.']);
+
+        foreach (['off', 'low', 'medium', 'high', 'max', null] as $effort) {
+            $this->send('Halo', ['effort' => $effort], $model);
+        }
+
+        $this->assertSame(
+            [['none', null], [null, 512], [null, 2048], [null, 8192], [null, null], [null, null]],
+            $this->sent()->map(fn ($request) => [$request['reasoning_effort'] ?? null, $request['thinking_budget_tokens'] ?? null])->all(),
+        );
+        $this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Halo', 'effort' => 'on'])->assertUnprocessable();
+    }
+
+    public function test_tingkat_yang_dilaporkan_model_dikirim_apa_adanya(): void
+    {
+        $model = ProviderModel::factory()->create(['efforts' => [Effort::Low, Effort::High]]);
+        $this->fakeSteps(['Satu.', 'Dua.']);
 
-        $this->send('Halo', ['effort' => 'off'], $model);
-        $this->send('Halo', ['effort' => 'on'], $model);
+        $this->send('Halo', ['effort' => 'low'], $model);
         $this->send('Halo', [], $model);
 
-        $this->assertSame(['none', null, null], $this->sent()->map(fn ($request) => $request['reasoning_effort'] ?? null)->all());
-        $this->assertSame(['off', 'on', null], ConversationMessage::query()->where('role', 'assistant')->orderBy('id')->get()->map(fn ($answer) => $answer->meta['effort'])->all());
+        $this->assertSame([['low', null], [null, null]], $this->sent()->map(fn ($request) => [$request['reasoning_effort'] ?? null, $request['thinking_budget_tokens'] ?? null])->all());
+        $this->assertSame(['low', null], ConversationMessage::query()->where('role', 'assistant')->orderBy('id')->get()->map(fn ($answer) => $answer->meta['effort'])->all());
     }
 
     public function test_effort_dikirim_ke_claude_dan_diingat_percakapannya(): void
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
php artisan test --compact tests/Feature/EffortTest.php
```

Hasil: 3 dari 12 tes gagal, karena model lokal hanya mengenal `off` dan `on`, dan keterangan model yang belum dimuat terhapus.

- [ ] **Langkah 3: Tingkat, batas token, dan keterangan model**

**`app/Ai/ChatAgent.php`** (ubah)

```diff
diff --git a/app/Ai/ChatAgent.php b/app/Ai/ChatAgent.php
index d510286..7fcc8a9 100644
--- a/app/Ai/ChatAgent.php
+++ b/app/Ai/ChatAgent.php
@@ -93,7 +93,7 @@ public function tools(): array
 
     public function providerOptions(Lab|string $provider): array
     {
-        return $this->effort?->requestOptions($this->model->provider->driver) ?? [];
+        return $this->effort?->requestOptions($this->model) ?? [];
     }
 
     public function messages(): iterable
```

**`app/Ai/Effort.php`** (ubah)

```diff
diff --git a/app/Ai/Effort.php b/app/Ai/Effort.php
index 80cced4..64d2cbe 100644
--- a/app/Ai/Effort.php
+++ b/app/Ai/Effort.php
@@ -2,13 +2,15 @@
 
 namespace App\Ai;
 
+use App\Models\ProviderModel;
+
 /**
  * Seberapa dalam model berpikir. Nilainya sama dengan yang dikenal penyedia.
  */
 enum Effort: string
 {
-    /** Untuk model yang hanya bisa berpikir atau tidak. */
     case Off = 'off';
+    /** Laporan model yang hanya bisa berpikir atau tidak. Pengguna memilih tingkat di bawah ini sebagai gantinya. */
     case On = 'on';
 
     case Low = 'low';
@@ -33,13 +35,13 @@ public static function known(array $reported): array
      *
      * @return array<string, mixed>
      */
-    public function requestOptions(ProviderDriver $driver): array
+    public function requestOptions(ProviderModel $model): array
     {
         return match (true) {
-            $driver === ProviderDriver::Anthropic => ['output_config' => ['effort' => $this->value]],
+            $model->provider->driver === ProviderDriver::Anthropic => ['output_config' => ['effort' => $this->value]],
             $this === self::Off => ['reasoning_effort' => 'none'],
-            // Berpikir adalah keadaan biasa untuk model yang bisa mematikannya.
-            $this === self::On => [],
+            // Model ini mengabaikan nama tingkat, tetapi mematuhi batas token. Tanpa batas, model berpikir selama yang dibutuhkannya.
+            $model->onlyTogglesThinking() => array_filter(['thinking_budget_tokens' => config("chat.thinking_tokens.{$this->value}")]),
             default => ['reasoning_effort' => $this->value],
         };
     }
```

**`app/Ai/ModelCatalog.php`** (ubah)

```diff
diff --git a/app/Ai/ModelCatalog.php b/app/Ai/ModelCatalog.php
index ec88fee..77af208 100644
--- a/app/Ai/ModelCatalog.php
+++ b/app/Ai/ModelCatalog.php
@@ -86,11 +86,12 @@ public function store(Provider $provider, array $available): array
      */
     public function describe(Provider $provider, ?Collection $available = null): void
     {
-        $available = ($available ?? collect($this->fetch($provider)))->keyBy('model');
+        // LM Studio bisa hanya mendaftarkan model yang sedang dimuat, jadi yang lain dicari di alamat khususnya.
+        $available = ($available ?? collect($this->fetch($provider)))->keyBy('model')->union($this->lmStudio->models($provider));
 
         // Disimpan sekaligus dengan alasan yang sama seperti di store().
         ProviderModel::query()->upsert($provider->models()->get()->map(function (ProviderModel $model) use ($available): array {
-            $details = $available->get($model->model, []);
+            $details = $available->get($model->model) ?? ['efforts' => $model->efforts?->all(), 'is_extra' => $model->is_extra];
 
             return [
                 'provider_id' => $model->provider_id,
```

**`app/Ai/SummaryAgent.php`** (ubah)

```diff
diff --git a/app/Ai/SummaryAgent.php b/app/Ai/SummaryAgent.php
index dff5d24..60688c5 100644
--- a/app/Ai/SummaryAgent.php
+++ b/app/Ai/SummaryAgent.php
@@ -38,6 +38,6 @@ public function instructions(): string
 
     public function providerOptions(Lab|string $provider): array
     {
-        return $this->effort?->requestOptions($this->model->provider->driver) ?? [];
+        return $this->effort?->requestOptions($this->model) ?? [];
     }
 }
```

**`app/Http/Controllers/ChatController.php`** (ubah)

```diff
diff --git a/app/Http/Controllers/ChatController.php b/app/Http/Controllers/ChatController.php
index c04dd5a..5a07a32 100644
--- a/app/Http/Controllers/ChatController.php
+++ b/app/Http/Controllers/ChatController.php
@@ -86,7 +86,7 @@ private function page(?Conversation $conversation): Response
                     'is_extra' => $model->is_extra,
                     // Untuk varian, effort-nya sudah pasti. Yang lain bisa dipilih.
                     'variant' => $model->variant()['effort'] ?? null,
-                    'efforts' => $model->efforts ?? [],
+                    'efforts' => $model->choices(),
                     'account' => $model->provider->driver->usesAccount() ? $model->provider->driver : null,
                 ]),
             'undescribedProviders' => fn () => ProviderModel::usable()->whereNull('details_at')->distinct()->pluck('provider_id'),
```

**`app/Models/ProviderModel.php`** (ubah)

```diff
diff --git a/app/Models/ProviderModel.php b/app/Models/ProviderModel.php
index 5e163f0..aa10cdd 100644
--- a/app/Models/ProviderModel.php
+++ b/app/Models/ProviderModel.php
@@ -24,7 +24,7 @@
  * @property ?bool $supports_tools kosong berarti belum diketahui
  * @property bool $is_enabled
  * @property bool $is_default
- * @property ?Collection<int, Effort> $efforts tingkat effort yang diterima model ini
+ * @property ?Collection<int, Effort> $efforts tingkat effort menurut penyedianya. Yang bisa dipilih ada di choices()
  * @property ?int $context_window ukuran konteks dalam token. Kosong berarti belum diketahui
  * @property bool $is_extra model lama, yang tampil di bawah "Model lainnya"
  * @property ?Carbon $details_at kapan keterangan di atas terakhir diambil dari penyedia
@@ -128,6 +128,23 @@ public function shortName(): string
 
     public function accepts(Effort $effort): bool
     {
-        return $this->efforts?->contains($effort) ?? false;
+        return in_array($effort, $this->choices(), true);
+    }
+
+    /**
+     * Tingkat yang bisa dipilih pengguna.
+     *
+     * @return list<Effort>
+     */
+    public function choices(): array
+    {
+        return $this->onlyTogglesThinking()
+            ? [Effort::Off, Effort::Low, Effort::Medium, Effort::High, Effort::Max]
+            : $this->efforts?->all() ?? [];
+    }
+
+    public function onlyTogglesThinking(): bool
+    {
+        return $this->efforts?->contains(Effort::On) ?? false;
     }
 }
```

**`config/chat.php`** (ubah)

```diff
diff --git a/config/chat.php b/config/chat.php
index 88d744e..9d7a605 100644
--- a/config/chat.php
+++ b/config/chat.php
@@ -8,6 +8,9 @@
     // Batas waktu menunggu model, dalam detik. Model lokal bisa lama saat pertama dimuat.
     'request_timeout' => 600,
 
+    // Batas berpikir setiap langkah untuk model lokal yang hanya bisa berpikir atau tidak. Tingkat Maks tidak dibatasi.
+    'thinking_tokens' => ['low' => 512, 'medium' => 2_048, 'high' => 8_192],
+
     // Panjang judul percakapan yang diambil dari pesan pertama.
     'title_length' => 60,
 
```

- [ ] **Langkah 4: Tandai model lokal supaya keterangannya diambil ulang**

**`database/migrations/2026_12_26_000013_refresh_local_model_details.php`** (baru)

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /** Keterangan model lokal yang belum dimuat pernah terhapus, jadi halaman obrolan diminta mengambilnya lagi. */
    public function up(): void
    {
        DB::table('provider_models')
            ->whereIn('provider_id', DB::table('providers')->where('is_local', true)->select('id'))
            ->update(['details_at' => null]);
    }
};
```

- [ ] **Langkah 5: Jalankan tes dan build**

```powershell
vendor\bin\pint --dirty --format agent
php artisan test --compact
npm test
npm run build
```

Hasil: 592 tes PHP lulus, 122 tes JavaScript lulus, dan build berhasil.

- [ ] **Langkah 6: Salin database, lalu jalankan migrasi**

```powershell
python -I -X utf8 -c "import sqlite3; a=sqlite3.connect('file:database/database.sqlite?mode=ro',uri=True); b=sqlite3.connect('database/database-sebelum-tahap-12.sqlite'); a.backup(b)"
php artisan migrate --force
```

Hasil: salinannya punya jumlah baris yang sama, dan satu migrasi dijalankan. Yang berubah hanya `details_at` milik model lokal.

- [ ] **Langkah 7: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --no-merges --format=%an)" -c user.email="$(git log -1 --no-merges --format=%ae)" commit -m "feat: tingkat berpikir untuk model lokal" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 2: Isi pikiran di server

**Files:**
- Create: `app/Chat/Thinking.php`
- Modify: `app/Chat/ConversationPresenter.php`, `app/Chat/SendMessage.php`, `app/Chat/TurnContext.php`, `app/Chat/TurnRecorder.php`, `app/Claude/ClaudeProgram.php`
- Test: `tests/Feature/AntigravityTurnTest.php`, `tests/Feature/SendMessageTest.php`, `tests/Feature/ThinkingTest.php`

**Interfaces:**
- Consumes: kejadian `ReasoningDelta`, `TextDelta`, `ToolInputStart`, dan `ToolCall` dari SDK.
- Produces:
  - `Thinking::add(string $delta): string`, `end(): ?int`, dan `meta(): array`
  - `TurnContext::$thinking`
  - Kejadian `['type' => 'thinking', 'delta' => string]` dan `['type' => 'thought', 'seconds' => int]`
  - `messages.*.thinking` berisi `null` atau `['text' => string, 'seconds' => ?int]`

- [ ] **Langkah 1: Tulis tes yang gagal**

**`tests/Feature/AntigravityTurnTest.php`** (ubah)

```diff
diff --git a/tests/Feature/AntigravityTurnTest.php b/tests/Feature/AntigravityTurnTest.php
index e4532c7..bb4133c 100644
--- a/tests/Feature/AntigravityTurnTest.php
+++ b/tests/Feature/AntigravityTurnTest.php
@@ -36,7 +36,7 @@ public function test_jawaban_mengalir_dan_tersimpan_lalu_sesinya_dihapus(): void
 
         $events = $this->send('Halo "100%" & <b>', model: $this->geminiModel());
 
-        $this->assertSame(['Halo', ' juga'], array_values(array_filter(array_column($events, 'delta'))));
+        $this->assertSame(['Halo', ' juga'], collect($events)->where('type', 'text')->pluck('delta')->all());
         $this->assertSame('done', last($events)['type']);
         $this->assertSame(['Halo "100%" & <b>'], $this->antigravityQuestions());
         $this->assertSame(['gemini-a-high'], $this->antigravityReceived('model')->all());
```

**`tests/Feature/SendMessageTest.php`** (ubah)

```diff
diff --git a/tests/Feature/SendMessageTest.php b/tests/Feature/SendMessageTest.php
index 0ea48f5..5cad35b 100644
--- a/tests/Feature/SendMessageTest.php
+++ b/tests/Feature/SendMessageTest.php
@@ -66,11 +66,7 @@ public function test_halaman_terus_menerima_tanda_selama_model_berpikir(): void
         $events = $this->events($this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Ibu kota Indonesia?']));
 
         // Tanpa tanda berulang, nginx memutus aliran setelah 60 detik tanpa data.
-        $this->assertSame([
-            ['type' => 'thinking'], ['type' => 'thinking'], ['type' => 'thinking'],
-            ['type' => 'text', 'delta' => 'Jakarta'],
-            ['type' => 'done'],
-        ], array_slice($events, 1));
+        $this->assertCount(3, array_filter($events, fn (array $event): bool => $event['type'] === 'thinking'));
         $this->assertSame('Jakarta', ConversationMessage::query()->where('role', 'assistant')->sole()->content);
     }
 
```

**`tests/Feature/ThinkingTest.php`** (baru)

```php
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
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
php artisan test --compact tests/Feature/AntigravityTurnTest.php tests/Feature/SendMessageTest.php tests/Feature/ThinkingTest.php
```

Hasil: 10 dari 49 tes gagal, karena kelas `Thinking` belum ada dan isi pikirannya belum dikirim.

- [ ] **Langkah 3: Kumpulkan, alirkan, dan simpan**

**`app/Chat/ConversationPresenter.php`** (ubah)

```diff
diff --git a/app/Chat/ConversationPresenter.php b/app/Chat/ConversationPresenter.php
index af52ea5..ce526ac 100644
--- a/app/Chat/ConversationPresenter.php
+++ b/app/Chat/ConversationPresenter.php
@@ -64,6 +64,7 @@ public function messages(Conversation $conversation): array
                     ])->all(),
                 'skill_drafts' => $drafts->get($message->id, collect())
                     ->map(fn (SkillDraft $draft): array => $draft->summary())->all(),
+                'thinking' => $message->meta['thinking'] ?? $this->earlierThinking($message),
                 'files' => $message->meta['files'] ?? [],
                 'skills' => array_column($message->meta['skills'] ?? [], 'name'),
                 'sources' => collect($message->meta['sources'] ?? [])
@@ -75,6 +76,18 @@ public function messages(Conversation $conversation): array
             ])->all();
     }
 
+    /**
+     * Pikiran jawaban lama hanya tersimpan di langkahnya, tanpa lamanya.
+     *
+     * @return array{text: string, seconds: null}|null
+     */
+    private function earlierThinking(ConversationMessage $message): ?array
+    {
+        $text = collect($message->steps ?? [])->pluck('reasoning')->filter()->implode("\n\n");
+
+        return $text === '' ? null : ['text' => $text, 'seconds' => null];
+    }
+
     /**
      * Percakapan lama yang dipakai menjawab. Yang sudah dihapus tidak ikut.
      *
```

**`app/Chat/SendMessage.php`** (ubah)

```diff
diff --git a/app/Chat/SendMessage.php b/app/Chat/SendMessage.php
index ad4578f..0dd8bc7 100644
--- a/app/Chat/SendMessage.php
+++ b/app/Chat/SendMessage.php
@@ -92,6 +92,10 @@ public function handle(PendingTurn $turn): Generator
                     return;
                 }
 
+                if (($event instanceof TextDelta || $event instanceof ToolInputStart || $event instanceof ToolCall) && $seconds = $context->thinking->end()) {
+                    yield ['type' => 'thought', 'seconds' => $seconds];
+                }
+
                 if ($event instanceof TextDelta) {
                     // SDK memisahkan teks sebelum dan sesudah pemakaian alat dengan satu baris kosong.
                     $delta = ($startsNewPart && $partial !== '' ? "\n\n" : '').$event->delta;
@@ -115,7 +119,7 @@ public function handle(PendingTurn $turn): Generator
                     yield ['type' => 'progress'];
                 } elseif ($event instanceof ReasoningDelta) {
                     // Dikirim setiap kali, karena nginx memutus aliran yang diam selama 60 detik.
-                    yield ['type' => 'thinking'];
+                    yield ['type' => 'thinking', 'delta' => $context->thinking->add($event->delta)];
                 } elseif ($event instanceof Waiting) {
                     yield ['type' => 'progress'];
                 }
```

**`app/Chat/Thinking.php`** (baru)

```php
<?php

namespace App\Chat;

/**
 * Isi pikiran model selama satu giliran, dan lamanya. Waktu memuat model dan menjalankan alat tidak dihitung.
 */
class Thinking
{
    private string $text;

    private float $seconds;

    private ?float $startedAt = null;

    private bool $startsNewPart = true;

    /**
     * @param  array{text: string, seconds: ?int}|null  $earlier  pikiran sebelum jawabannya dijeda
     */
    public function __construct(?array $earlier = null)
    {
        $this->text = $earlier['text'] ?? '';
        $this->seconds = $earlier['seconds'] ?? 0;
    }

    /**
     * @param  string  $delta  kosong kalau penyedianya tidak mengirim isinya
     * @return string yang perlu ditambahkan ke tampilan
     */
    public function add(string $delta): string
    {
        $this->startedAt ??= $this->now();

        if ($delta === '') {
            return '';
        }

        $added = ($this->startsNewPart && $this->text !== '' ? "\n\n" : '').$delta;
        $this->startsNewPart = false;
        $this->text .= $added;

        return $added;
    }

    /**
     * @return ?int lama berpikir sejauh ini dalam detik, atau kosong kalau modelnya memang tidak sedang berpikir
     */
    public function end(): ?int
    {
        if ($this->startedAt === null) {
            return null;
        }

        $this->seconds += $this->now() - $this->startedAt;
        $this->startedAt = null;
        $this->startsNewPart = true;

        return $this->wholeSeconds();
    }

    /**
     * @return array{thinking?: array{text: string, seconds: int}}
     */
    public function meta(): array
    {
        $this->end();

        return $this->text === '' && $this->seconds === 0.0 ? [] : ['thinking' => ['text' => trim($this->text), 'seconds' => $this->wholeSeconds()]];
    }

    private function wholeSeconds(): int
    {
        return max(1, (int) round($this->seconds));
    }

    private function now(): float
    {
        return now()->getPreciseTimestamp() / 1_000_000;
    }
}
```

**`app/Chat/TurnContext.php`** (ubah)

```diff
diff --git a/app/Chat/TurnContext.php b/app/Chat/TurnContext.php
index 013c1fb..9526ccf 100644
--- a/app/Chat/TurnContext.php
+++ b/app/Chat/TurnContext.php
@@ -22,6 +22,7 @@ private function __construct(
         public TurnFiles $files,
         public TurnCommands $commands,
         public TurnSkills $skills,
+        public Thinking $thinking,
     ) {}
 
     public static function for(PendingTurn $turn): self
@@ -34,6 +35,7 @@ public static function for(PendingTurn $turn): self
             $files,
             TurnCommands::for($turn, $files),
             TurnSkills::for($turn, $files),
+            new Thinking($turn->resumes?->meta['thinking'] ?? null),
         );
     }
 
@@ -59,7 +61,7 @@ public function materials(): array
     }
 
     /**
-     * @return array{local: bool, sources: list<string>, files: list<string>, used_files: bool, secret: bool, skills: list<array{id: int, name: string}>}
+     * @return array{local: bool, sources: list<string>, files: list<string>, used_files: bool, secret: bool, skills: list<array{id: int, name: string}>, thinking?: array{text: string, seconds: int}}
      */
     public function meta(): array
     {
@@ -69,6 +71,7 @@ public function meta(): array
             'sources' => $this->memory->sources(),
             ...$this->files->meta(),
             ...$this->skills->meta(),
+            ...$this->thinking->meta(),
         ];
     }
 }
```

**`app/Chat/TurnRecorder.php`** (ubah)

```diff
diff --git a/app/Chat/TurnRecorder.php b/app/Chat/TurnRecorder.php
index 680a6e2..956a3f9 100644
--- a/app/Chat/TurnRecorder.php
+++ b/app/Chat/TurnRecorder.php
@@ -105,7 +105,7 @@ public function recordStopped(PendingTurn $turn, string $partial, TurnContext $c
             $this->storeUserMessage($turn);
 
             // Jawaban kosong tetap disimpan kalau ada yang perlu ditampilkan di bawahnya.
-            if ($partial !== '' || $this->memories->hasUnattached($turn->conversationId) || $this->proposals->hasUnattached($turn->conversationId) || $this->skills->hasUnattached($turn->conversationId)) {
+            if ($partial !== '' || $context->thinking->meta() !== [] || $this->memories->hasUnattached($turn->conversationId) || $this->proposals->hasUnattached($turn->conversationId) || $this->skills->hasUnattached($turn->conversationId)) {
                 $this->storeAnswer($turn, $partial, MessageStatus::Completed, $context, ['stopped' => true]);
             }
         });
```

- [ ] **Langkah 4: Minta ringkasan pikiran dari Claude Code**

**`app/Claude/ClaudeProgram.php`** (ubah)

```diff
diff --git a/app/Claude/ClaudeProgram.php b/app/Claude/ClaudeProgram.php
index bc88d67..87ec317 100644
--- a/app/Claude/ClaudeProgram.php
+++ b/app/Claude/ClaudeProgram.php
@@ -127,7 +127,7 @@ public function open(string $instructions, ?string $model = null, bool $hasTools
             $process = $this->process($needsNewestModels)->input($input)->forever()->start([
                 ...$command,
                 '-p', '--input-format', 'stream-json', '--output-format', 'stream-json', '--verbose', '--include-partial-messages',
-                '--no-session-persistence', '--restricted', '--tools=', '--setting-sources=', '--disable-slash-commands', '--no-chrome',
+                '--no-session-persistence', '--restricted', '--tools=', '--setting-sources=', '--settings', json_encode(['showThinkingSummaries' => true]), '--disable-slash-commands', '--no-chrome',
                 '--strict-mcp-config', '--mcp-config', json_encode(['mcpServers' => $hasTools ? [self::TOOL_SERVER => ['type' => 'sdk', 'name' => self::TOOL_SERVER]] : (object) []]),
                 '--permission-mode', 'dontAsk', ...$hasTools ? ['--allowedTools', self::TOOL_PREFIX.'*'] : [],
                 '--max-turns', (string) $maxTurns,
```

- [ ] **Langkah 5: Jalankan tes dan build**

```powershell
vendor\bin\pint --dirty --format agent
php artisan test --compact
npm test
npm run build
```

Hasil: 603 tes PHP lulus, 122 tes JavaScript lulus, dan build berhasil.

- [ ] **Langkah 6: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --no-merges --format=%an)" -c user.email="$(git log -1 --no-merges --format=%ae)" commit -m "feat: isi pikiran model disimpan dan dikirim ke halaman" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 3: Pilihan dan isi pikiran di halaman

**Files:**
- Create: `resources/js/Components/ThoughtBlock.vue`, `resources/js/lib/thought.js`
- Modify: `resources/js/Components/MessageItem.vue`, `resources/js/Components/ModelPicker.vue`, `resources/js/Pages/Chat.vue`, `resources/js/composables/useTurn.js`, `resources/js/lib/models.js`
- Test: `resources/js/lib/models.test.js`, `resources/js/lib/thought.test.js`

**Interfaces:**
- Consumes: `models.*.efforts`, `models.*.is_local`, `messages.*.thinking`, serta kejadian `thinking` dan `thought` dari tugas 1 dan 2.
- Produces:
  - `effortNote(family, effort): string` dan `family.isLocal` di `lib/models.js`
  - `thoughtLabel({ seconds, isActive }): string` di `lib/thought.js`
  - `ThoughtBlock.vue` (`thinking`, `v-model:open`) dan `MessageItem.vue` dengan `v-model:showsThought`
  - `turn.thought` dan `turn.thoughtSeconds` dari `useTurn()`

- [ ] **Langkah 1: Tulis tes yang gagal**

**`resources/js/lib/models.test.js`** (ubah)

```diff
diff --git a/resources/js/lib/models.test.js b/resources/js/lib/models.test.js
index 1df52a1..8c0d483 100644
--- a/resources/js/lib/models.test.js
+++ b/resources/js/lib/models.test.js
@@ -1,5 +1,5 @@
 import { describe, expect, it } from 'vitest';
-import { familyOf, levelOf, toFamilies } from './models';
+import { effortNote, familyOf, levelOf, toFamilies } from './models';
 
 const model = (id, name, extra = {}) => ({ id, name, provider: 'Claude', is_extra: false, variant: null, efforts: [], ...extra });
 const gemini = (id, name, variant) => model(id, name, { provider: 'Gemini', variant });
@@ -42,13 +42,27 @@ describe('levelOf', () => {
         expect(levelOf(familyOf(families, 3), null)).toEqual({ effort: 'low', modelId: 5 });
     });
 
-    it('memilih Berpikir untuk model yang hanya bisa berpikir atau tidak', () => {
-        const [local] = toFamilies([model(7, 'Lokal', { efforts: ['off', 'on'] })]);
+    it('menganggap pilihan lama Berpikir sebagai Maks', () => {
+        const [local] = toFamilies([model(7, 'Lokal', { efforts: ['off', 'low', 'medium', 'high', 'max'] })]);
 
-        expect(levelOf(local, null).effort).toBe('on');
+        expect(levelOf(local, 'on').effort).toBe('max');
+        expect(levelOf(local, null).effort).toBe('medium');
     });
 
     it('membiarkan model tanpa pilihan effort', () => {
         expect(levelOf(familyOf(families, 2), 'high')).toEqual({ effort: null, modelId: 2 });
     });
 });
+
+describe('effortNote', () => {
+    const [local, online] = toFamilies([model(7, 'Lokal', { is_local: true, efforts: ['off', 'max'] }), model(8, 'Opus', { efforts: ['low', 'max'] })]);
+
+    it('menjelaskan tingkat model lokal', () => {
+        expect(effortNote(local, 'max')).toBe('Berpikir tanpa batas');
+    });
+
+    it('mengingatkan kuota untuk tingkat tertinggi model online', () => {
+        expect(effortNote(online, 'max')).toBe('Kuota lebih cepat habis');
+        expect(effortNote(online, 'low')).toBe('');
+    });
+});
```

**`resources/js/lib/thought.test.js`** (baru)

```js
import { describe, expect, it } from 'vitest';
import { thoughtLabel } from './thought';

describe('thoughtLabel', () => {
    it('menyebutkan lamanya', () => {
        expect(thoughtLabel({ text: 'a', seconds: 12 })).toBe('Berpikir selama 12 detik');
        expect(thoughtLabel({ text: 'a', seconds: 65 })).toBe('Berpikir selama 1 menit 5 detik');
        expect(thoughtLabel({ text: 'a', seconds: 120 })).toBe('Berpikir selama 2 menit');
    });

    it('mengenali jawaban lama yang lamanya tidak tercatat', () => {
        expect(thoughtLabel({ text: 'a', seconds: null })).toBe('Proses berpikir');
    });

    it('mengatakan kalau belum selesai', () => {
        expect(thoughtLabel({ text: 'a', seconds: 4, isActive: true })).toBe('Sedang berpikir…');
    });
});
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
npm test
```

Hasil: 3 tes gagal dan `thought.test.js` gagal dimuat, karena `effortNote()` belum ada dan pilihan lama belum diterjemahkan.

- [ ] **Langkah 3: Nama, keterangan, dan tulisannya**

**`resources/js/lib/models.js`** (ubah)

```diff
diff --git a/resources/js/lib/models.js b/resources/js/lib/models.js
index 71c7e16..66170bf 100644
--- a/resources/js/lib/models.js
+++ b/resources/js/lib/models.js
@@ -1,7 +1,6 @@
 /** Nama setiap tingkat effort, dari yang paling ringan. */
 export const EFFORTS = {
     off: 'Langsung jawab',
-    on: 'Berpikir',
     low: 'Rendah',
     medium: 'Sedang',
     high: 'Tinggi',
@@ -11,22 +10,33 @@ export const EFFORTS = {
 
 const ORDER = Object.keys(EFFORTS);
 
-/** Dipakai sebelum pengguna memilih, menurut urutan ini. */
-const USUAL = ['medium', 'on'];
+/** Dipakai sebelum pengguna memilih. */
+const USUAL = 'medium';
+
+/** Pilihan "Berpikir" dari versi lama, yang masih tersimpan di browser dan di percakapan lama. */
+const RENAMED = { on: 'max' };
+
+const LOCAL_NOTES = {
+    off: 'Paling cepat',
+    low: 'Berpikir singkat',
+    medium: 'Berpikir secukupnya',
+    high: 'Berpikir lama',
+    max: 'Berpikir tanpa batas',
+};
 
 /**
  * Satukan varian yang hanya berbeda effort, supaya tampil sebagai satu model. Setiap tingkatnya menyebutkan model yang dipakai.
  *
- * @returns {{ key: string, name: string, provider: string, isExtra: boolean, modelId: number, levels: { effort: string, modelId: number }[] }[]}
+ * @returns {{ key: string, name: string, provider: string, isExtra: boolean, isLocal: boolean, modelId: number, levels: { effort: string, modelId: number }[] }[]}
  */
 export function toFamilies(models) {
     const families = new Map();
 
-    for (const { id, name, provider, is_extra: isExtra, variant, efforts } of models) {
+    for (const { id, name, provider, is_extra: isExtra, is_local: isLocal = false, variant, efforts } of models) {
         const key = variant ? `${provider}/${name}` : `${provider}/${name}/${id}`;
 
         if (!families.has(key)) {
-            families.set(key, { key, name, provider, isExtra, modelId: id, levels: [] });
+            families.set(key, { key, name, provider, isExtra, isLocal, modelId: id, levels: [] });
         }
 
         families.get(key).levels.push(...(variant ? [variant] : efforts).map((effort) => ({ effort, modelId: id })));
@@ -51,5 +61,14 @@ export function familyOf(families, modelId) {
 export function levelOf(family, wanted) {
     const find = (effort) => family.levels.find((level) => level.effort === effort);
 
-    return find(wanted) ?? USUAL.map(find).find(Boolean) ?? family.levels[0] ?? { effort: null, modelId: family.modelId };
+    return find(RENAMED[wanted] ?? wanted) ?? find(USUAL) ?? family.levels[0] ?? { effort: null, modelId: family.modelId };
+}
+
+/** Akibat memilih tingkat ini, atau kosong kalau tidak ada yang perlu dikatakan. */
+export function effortNote(family, effort) {
+    if (family.isLocal) {
+        return LOCAL_NOTES[effort] ?? '';
+    }
+
+    return effort === 'max' ? 'Kuota lebih cepat habis' : '';
 }
```

**`resources/js/lib/thought.js`** (baru)

```js
/**
 * @param {{ text: string, seconds: number|null, isActive?: boolean }} thinking
 */
export function thoughtLabel({ seconds, isActive = false }) {
    if (isActive) {
        return 'Sedang berpikir…';
    }

    if (!seconds) {
        return 'Proses berpikir';
    }

    const minutes = Math.floor(seconds / 60);

    return `Berpikir selama ${[minutes && `${minutes} menit`, seconds % 60 && `${seconds % 60} detik`].filter(Boolean).join(' ')}`;
}
```

- [ ] **Langkah 4: Tampilannya**

**`resources/js/Components/MessageItem.vue`** (ubah)

```diff
diff --git a/resources/js/Components/MessageItem.vue b/resources/js/Components/MessageItem.vue
index 961d232..149ddde 100644
--- a/resources/js/Components/MessageItem.vue
+++ b/resources/js/Components/MessageItem.vue
@@ -10,6 +10,7 @@ import FilePlan from './FilePlan.vue';
 import MemoryChanges from './MemoryChanges.vue';
 import MessageEditor from './MessageEditor.vue';
 import SkillDraft from './SkillDraft.vue';
+import ThoughtBlock from './ThoughtBlock.vue';
 
 const props = defineProps({
     message: { type: Object, required: true },
@@ -27,6 +28,8 @@ const props = defineProps({
 /** Teks pengganti yang sedang ditulis, atau null kalau pesan ini tidak sedang diedit. */
 const draft = defineModel('draft', { type: String, default: null });
 
+const showsThought = defineModel('showsThought', { type: Boolean, default: false });
+
 defineEmits(['retry', 'resume', 'command-started', 'decided', 'plan-undone', 'edit', 'edit-cancelled', 'edit-sent', 'delete']);
 
 // Tombolnya selalu terlihat di layar sentuh, karena di sana tidak ada kursor yang bisa diarahkan.
@@ -74,6 +77,7 @@ const html = computed(() => (props.message.role === 'assistant' ? toSafeHtml(pro
 
     <article v-else class="group space-y-2">
         <p class="text-xs font-medium text-stone-500 dark:text-stone-400">{{ message.model }}</p>
+        <ThoughtBlock v-if="message.thinking" v-model:open="showsThought" :thinking="message.thinking" />
         <!-- eslint-disable-next-line vue/no-v-html -- sudah disaring oleh toSafeHtml -->
         <div v-if="message.text" class="markdown" v-html="html" />
         <p v-if="message.status === 'stopped'" class="text-sm text-stone-500">Dihentikan</p>
```

**`resources/js/Components/ModelPicker.vue`** (ubah)

```diff
diff --git a/resources/js/Components/ModelPicker.vue b/resources/js/Components/ModelPicker.vue
index 1278f50..d755ac5 100644
--- a/resources/js/Components/ModelPicker.vue
+++ b/resources/js/Components/ModelPicker.vue
@@ -1,6 +1,6 @@
 <script setup>
 import { computed, nextTick, ref, useId, useTemplateRef } from 'vue';
-import { EFFORTS } from '../lib/models';
+import { effortNote, EFFORTS } from '../lib/models';
 import { matches } from '../lib/search';
 import AppIcon from './AppIcon.vue';
 
@@ -163,17 +163,17 @@ function choose(key) {
                 <p v-if="options.length === 0" class="px-3 py-2 text-sm text-stone-500" role="status">Tidak ada model yang cocok.</p>
             </div>
 
-            <fieldset v-if="selected?.levels.length" class="border-t border-stone-200 px-3 py-2.5 dark:border-stone-700" @mousedown.prevent>
+            <fieldset v-if="selected?.levels.length" class="min-w-0 border-t border-stone-200 px-3 py-2.5 dark:border-stone-700" @mousedown.prevent>
                 <legend class="sr-only">Effort</legend>
                 <p class="flex items-baseline justify-between gap-2 px-2 text-xs text-stone-500 dark:text-stone-400">
-                    <span class="font-medium">Effort {{ selected.name }}</span>
-                    <span v-if="effort === 'max'" class="text-amber-700 dark:text-amber-400">Kuota lebih cepat habis</span>
+                    <span class="min-w-0 truncate font-medium">Effort {{ selected.name }}</span>
+                    <span class="shrink-0" :class="{ 'text-amber-700 dark:text-amber-400': !selected.isLocal }">{{ effortNote(selected, effort) }}</span>
                 </p>
                 <div class="mt-1.5 flex rounded-lg bg-stone-100 p-0.5 dark:bg-stone-800">
                     <label
                         v-for="level in selected.levels"
                         :key="level.effort"
-                        class="flex-1 cursor-pointer rounded-md px-1 py-1 text-center text-sm text-stone-600 transition-colors hover:text-stone-900 has-checked:bg-white has-checked:font-medium has-checked:text-stone-900 has-checked:shadow-sm has-focus-visible:outline-2 has-focus-visible:outline-teal-600 dark:text-stone-400 dark:hover:text-stone-100 dark:has-checked:bg-stone-600 dark:has-checked:text-white"
+                        class="flex-auto cursor-pointer rounded-md px-1 py-1 text-center text-sm max-sm:text-xs text-stone-600 transition-colors hover:text-stone-900 has-checked:bg-white has-checked:font-medium has-checked:text-stone-900 has-checked:shadow-sm has-focus-visible:outline-2 has-focus-visible:outline-teal-600 dark:text-stone-400 dark:hover:text-stone-100 dark:has-checked:bg-stone-600 dark:has-checked:text-white"
                     >
                         <input type="radio" class="sr-only" :name="`${id}-effort`" :value="level.effort" :checked="level.effort === effort" @change="emit('choose-effort', level.effort)" />
                         {{ EFFORTS[level.effort] }}
```

**`resources/js/Components/ThoughtBlock.vue`** (baru)

```vue
<script setup>
import { computed } from 'vue';
import { toSafeHtml } from '../lib/markdown';
import { thoughtLabel } from '../lib/thought';
import AppIcon from './AppIcon.vue';

const props = defineProps({
    /** Lihat thoughtLabel di lib/thought.js. */
    thinking: { type: Object, required: true },
});

const isOpen = defineModel('open', { type: Boolean, default: false });

const label = computed(() => thoughtLabel(props.thinking));
// Isinya bertambah terus selama model berpikir, jadi hanya diolah kalau sedang dibaca.
const html = computed(() => (isOpen.value ? toSafeHtml(props.thinking.text) : ''));
</script>

<template>
    <p v-if="thinking.text === ''" class="text-sm text-stone-500 dark:text-stone-400">{{ label }}</p>
    <details v-else :open="isOpen" class="group/thought text-sm open:pb-2 text-stone-500 dark:text-stone-400" @toggle="isOpen = $event.target.open">
        <summary class="inline-flex cursor-pointer list-none items-center gap-1 rounded hover:text-stone-900 focus-visible:outline-2 focus-visible:outline-teal-600 dark:hover:text-stone-100">
            <span :class="{ 'animate-pulse': thinking.isActive }">{{ label }}</span>
            <AppIcon name="chevron" class="size-4! group-open/thought:rotate-180" />
        </summary>
        <!-- eslint-disable-next-line vue/no-v-html -- sudah disaring oleh toSafeHtml -->
        <div class="markdown mt-2 border-l-2 border-stone-200 pl-4 dark:border-stone-700" v-html="html" />
    </details>
</template>
```

**`resources/js/Pages/Chat.vue`** (ubah)

```diff
diff --git a/resources/js/Pages/Chat.vue b/resources/js/Pages/Chat.vue
index 806cc78..eaede4f 100644
--- a/resources/js/Pages/Chat.vue
+++ b/resources/js/Pages/Chat.vue
@@ -103,6 +103,11 @@ const commandPoll = usePoll(1000, { only: ['messages'] }, { autoStart: false });
 
 watch(isCommandActive, (isActive) => (isActive ? commandPoll.start() : commandPoll.stop()), { immediate: true });
 
+/** Pikiran dari giliran yang sedang tampil, atau null kalau modelnya belum berpikir. */
+const liveThinking = computed(() =>
+    turn.thought || turn.thoughtSeconds !== null ? { text: turn.thought, seconds: turn.thoughtSeconds, isActive: turn.phase === 'thinking' && !turn.activity } : null,
+);
+
 const shown = computed(() => {
     const saved = turn.replaces ? props.messages.slice(0, -turn.replaces) : props.messages;
 
@@ -110,7 +115,9 @@ const shown = computed(() => {
         // Lanjutannya tersimpan di jawaban yang sama, jadi langsung ditulis di sana.
         const paused = saved.at(-1);
 
-        return [...saved.slice(0, -1), { ...paused, text: [paused.text, turn.answer].filter(Boolean).join('\n\n') }];
+        const thinking = liveThinking.value ? { ...liveThinking.value, text: (paused.thinking?.text ?? '') + turn.thought } : paused.thinking;
+
+        return [...saved.slice(0, -1), { ...paused, thinking, text: [paused.text, turn.answer].filter(Boolean).join('\n\n') }];
     }
 
     // Tanpa pertanyaan berarti percakapannya hanya diringkas.
@@ -123,6 +130,22 @@ const shown = computed(() => {
         : saved;
 });
 
+const LIVE = 'jawaban';
+
+/** Jawaban yang isi pikirannya sedang dibuka. */
+const openThoughts = ref(new Set());
+
+function toggleThought(id, isOpen) {
+    openThoughts.value[isOpen ? 'add' : 'delete'](id);
+}
+
+// Yang dibuka saat model bekerja tetap terbuka setelah jawabannya tersimpan dengan nomornya sendiri.
+watch(isLive, () => {
+    if (openThoughts.value.delete(LIVE) && !isLive.value) {
+        toggleThought(props.messages.at(-1)?.id, true);
+    }
+});
+
 // Kotak tulisnya tetap elemen yang sama saat pindah dari tengah ke bawah, supaya tulisan yang gagal terkirim bisa dikembalikan.
 const isEmpty = computed(() => shown.value.length === 0);
 
@@ -131,6 +154,11 @@ const status = computed(() => {
         return 'Masih bekerja…';
     }
 
+    // Selama isi pikirannya mengalir, keterangannya ada di atas isi itu.
+    if (liveThinking.value?.isActive) {
+        return '';
+    }
+
     return { waiting: 'Menunggu model…', thinking: turn.activity || 'Sedang berpikir…', stopping: 'Menghentikan…' }[turn.phase] ?? '';
 });
 
@@ -235,7 +263,7 @@ function onScroll() {
 }
 
 watch(
-    () => [shown.value, turn.answer],
+    () => [shown.value, turn.answer, turn.thought],
     async () => {
         await nextTick();
 
@@ -304,6 +332,8 @@ watch(
                                 :edit-warning="editing?.id === message.id ? editWarning(messages, message.id) : ''"
                                 :edit-problem="editing?.id === message.id ? editing.problem : ''"
                                 :delete-warning="message.role === 'user' ? deleteWarning(messages, message.id) : ''"
+                                :shows-thought="openThoughts.has(message.id)"
+                                @update:shows-thought="toggleThought(message.id, $event)"
                                 @update:draft="editing.text = $event"
                                 @edit="editing = { id: message.id, text: message.text, problem: '' }"
                                 @edit-cancelled="editing = null"
@@ -318,7 +348,12 @@ watch(
                             <SummaryMarker v-for="summary in message.summaries" :key="summary.id" :summary="summary" />
                         </template>
 
-                        <MessageItem v-if="turn.answer && !turn.resumes" :message="{ role: 'assistant', text: turn.answer, model: turn.model, status: 'answering' }" />
+                        <MessageItem
+                            v-if="(turn.answer || liveThinking) && !turn.resumes"
+                            :message="{ role: 'assistant', text: turn.answer, model: turn.model, status: 'answering', thinking: liveThinking }"
+                            :shows-thought="openThoughts.has(LIVE)"
+                            @update:shows-thought="toggleThought(LIVE, $event)"
+                        />
                         <p v-if="status" class="flex animate-pulse items-center gap-2 text-sm text-stone-600 dark:text-stone-400" role="status"><AppMark class="size-5" />{{ status }}</p>
                     </div>
                 </div>
```

**`resources/js/composables/useTurn.js`** (ubah)

```diff
diff --git a/resources/js/composables/useTurn.js b/resources/js/composables/useTurn.js
index 2ac285a..4d5b646 100644
--- a/resources/js/composables/useTurn.js
+++ b/resources/js/composables/useTurn.js
@@ -6,7 +6,7 @@ import { post, RequestFailed } from '../lib/http';
 /** Bagian halaman yang berubah setelah satu giliran selesai. */
 export const TURN_PROPS = ['conversations', 'conversation', 'messages', 'activeTurn'];
 
-const idle = () => ({ phase: 'idle', id: null, conversationId: null, question: '', attachments: [], model: '', activity: '', answer: '', replaces: 0, resumes: false });
+const idle = () => ({ phase: 'idle', id: null, conversationId: null, question: '', attachments: [], model: '', activity: '', thought: '', thoughtSeconds: null, answer: '', replaces: 0, resumes: false });
 
 /**
  * Menjalankan satu giliran obrolan dari sisi browser.
@@ -31,6 +31,9 @@ export function useTurn() {
         } else if (event.type === 'thinking' && turn.phase !== 'stopping') {
             turn.phase = 'thinking';
             turn.activity = event.activity ?? '';
+            turn.thought += event.delta ?? '';
+        } else if (event.type === 'thought') {
+            turn.thoughtSeconds = event.seconds;
         } else if (event.type === 'compacting' && turn.phase !== 'stopping') {
             turn.phase = 'thinking';
             turn.activity = event.steps > 1 ? `Meringkas percakapan, bagian ${event.step} dari ${event.steps}…` : 'Meringkas percakapan…';
```

- [ ] **Langkah 5: Jalankan tes dan build**

```powershell
vendor\bin\pint --dirty --format agent
php artisan test --compact
npm test
npm run build
```

Hasil: 603 tes PHP lulus, 127 tes JavaScript lulus, dan build berhasil.

- [ ] **Langkah 6: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --no-merges --format=%an)" -c user.email="$(git log -1 --no-merges --format=%ae)" commit -m "feat: pilihan tingkat berpikir dan isi pikiran di halaman obrolan" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 4: Uji langsung dan kriteria selesai

**Files:**
- Modify: hanya kalau uji ini menemukan cacat. Setiap perbaikan diawali tes yang gagal.

**Interfaces:**
- Consumes: seluruh aplikasi.
- Produces: bukti untuk delapan kriteria berhasil di spesifikasi.

Langkah 2 dan 3 memakai database dan port terpisah serta akun tiruan. Matikan hanya program yang dinyalakan untuk uji ini.

- [ ] **Langkah 1: Semua tes otomatis (kriteria 6, 7, dan 8)**

```powershell
php artisan test --compact
npm test
vendor\bin\pint --format agent
npm run build
git status --short
```

Hasil: 603 tes PHP lulus, 127 tes JavaScript lulus, Pint tidak mengubah apa pun, build berhasil, dan `git status` hanya menampilkan `tmp/`.

- [ ] **Langkah 2: Di browser dengan model lokal (kriteria 1, 2, 3, 4, dan 8)**

Kirim soal hitungan dengan **Langsung jawab**, **Rendah**, dan **Maks**, lalu bandingkan token berpikirnya. Buka isi pikiran selama model berpikir, muat ulang halamannya, dan buka lagi. Pastikan model DeepSeek yang belum dimuat punya kelima tingkat. Ulangi di lebar 390 piksel dan di mode terang.

- [ ] **Langkah 3: Dengan Claude (kriteria 5)**

Kirim satu soal hitungan ke Haiku 5.5. Ringkasan pikirannya harus tampil. Ini memakai satu pesan dari kuota Claude.

- [ ] **Langkah 4: Aplikasi pengguna**

`http://localhost:8000/login` menjawab, jumlah percakapan dan pesannya sama seperti sebelum pemasangan kecuali yang ditambah pengguna sendiri, dan `storage/logs/laravel.log` tidak punya kesalahan baru dari aplikasi.

- [ ] **Langkah 5: Laporkan**

Tulis hasil setiap kriteria apa adanya. Setelah itu pakai superpowers:finishing-a-development-branch untuk menentukan cara menggabungkan cabang `tahap-12-tingkat-berpikir`.
