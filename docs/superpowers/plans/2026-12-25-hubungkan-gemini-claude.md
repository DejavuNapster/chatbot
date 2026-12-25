# Hubungkan Gemini dan Claude (Tahap 6) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Pengguna bisa menyambungkan Gemini dan Claude dengan API key lewat panduan tiga langkah, langsung tahu apakah key, kredit, dan modelnya bisa dipakai, dan tahu apa yang harus dilakukan saat penyedia menolak.

**Architecture:** `ModelCatalog` memeriksa key dengan mengambil daftar model sebelum apa pun disimpan. `ModelProbe` mengirim satu pesan pendek, karena hanya itu yang membuktikan kreditnya aktif. `ConnectionController` memakai keduanya dan menjawab dengan JSON untuk dialog `ConnectWizard.vue`. `ErrorTranslator` menjadi satu-satunya tempat pesan kesalahan disusun, dan dipakai di obrolan, **Tes koneksi**, dan panduan.

**Tech Stack:** Laravel 13, PHP 8.4, `laravel/ai` 1.7, SQLite, Inertia 3, Vue 3.5, Tailwind CSS 4, PHPUnit 12, Vitest 5. Tidak ada paket baru.

**Spesifikasi:** `docs/superpowers/specs/2026-12-25-hubungkan-gemini-claude-design.md`

## Global Constraints

- PHP 8.4, Laravel 13, SQLite, PHPUnit (bukan Pest). Frontend memakai JavaScript biasa, bukan TypeScript.
- Jangan menambah paket, folder dasar, tabel, atau kolom baru.
- `php` dan `composer` hanya tersedia di PowerShell, tidak di Git Bash. Semua perintah dijalankan dari `D:\HERD\chatbot`.
- Aplikasi pengguna berjalan dari folder yang sama di `http://localhost:8000`. Jendela servernya tidak dimatikan.
- Folder `tmp` berisi tangkapan layar pengguna. Jangan di-commit.
- Semua teks untuk pengguna berbahasa Indonesia.
- API key disimpan terenkripsi, tidak dikirim balik ke browser, dan tidak ditulis ke log, termasuk key yang ditolak.
- Key yang ditolak tidak menyimpan apa pun. Provider dari panduan tidak pernah ditandai lokal.
- Model bawaan hanya berubah kalau pengguna mencentangnya. Kalau tidak ada yang ditandai bawaan, yang ditandai adalah model yang memang sudah dipakai obrolan baru. (Diubah saat pelaksanaan: semula model yang baru ditambahkan mengambil alih. Kodenya ada di commit perbaikan setelah tugas 4.)
- Pesan percobaan tidak memuat riwayat, ingatan, alat, file, atau data pengguna lainnya.
- Nilai dolar kredit langganan tidak ditulis di aplikasi. Yang ada hanya tautan ke halaman resminya.
- Login langganan Claude Code atau Gemini CLI tidak dipakai ulang.
- Tes tidak boleh menghubungi penyedia AI sungguhan (`Http::preventStrayRequests()` di `TestCase`).
- Setiap komponen Vue punya satu elemen akar.
- Setelah mengubah PHP, jalankan `vendor\bin\pint --dirty --format agent`.

Blok bertanda **(baru)** adalah isi lengkap berkas. Blok bertanda **(ubah)** adalah `diff` yang bisa diterapkan dengan `git apply`.

## Hal yang sudah diuji di prototipe

Seluruh kode di rencana ini sudah dijalankan di salinan sementara. Jumlah tes yang tertulis berasal dari pengulangan tugas demi tugas. Uji di browser memakai database terpisah, key karangan, dan penyedia tiruan.

| Yang diuji di browser | Hasil |
|---|---|
| Key karangan dikirim ke server asli Google dan Anthropic | Keduanya ditolak dengan pesan yang benar, tidak ada yang tersimpan, dan key tetap di kolomnya |
| Proyek Gemini ditolak (403) | Pesan akun atau proyek, dengan tautan tagihan |
| Key diterima tetapi kredit habis, Gemini (402) dan Claude (400) | **Coba**, **Tes koneksi**, dan obrolan menampilkan pesan kredit habis dengan tautan resminya |
| Memilih model, mencoba, lalu mengobrol | Berjalan untuk Gemini dan Claude tiruan |
| Model bawaan | Tetap saat tidak dicentang, berubah saat dicentang |
| Isi permintaan ke Gemini | Selalu memuat `store: false` |
| Layar 390 piksel, Esc, perpindahan fokus | Berjalan |

Temuan yang membentuk kode, jangan dihapus walaupun terlihat berlebihan:

- **`set_time_limit(180)` di `ModelProbe`.** PHP di Windows menghitung waktu tunggu jaringan, dan berhenti setelah 30 detik. Model yang berpikir bisa lebih lama.
- **`regex` untuk API key.** Baris baru di dalam key menambah header lain ke permintaannya, dan pesan kesalahannya bisa memuat key.
- **`contact()` bertingkat di `ProviderController::test`.** Nama model hanya disebut kalau pesan percobaannya yang gagal. Alamat yang salah tidak boleh terlihat sebagai kesalahan model.
- **`StreamErrorException` di `ErrorTranslator`.** Penyedia bisa menolak setelah alirannya dimulai, tanpa status HTTP.
- **`relative` di tabel model (`ProviderCard.vue`).** Tanpa itu, teks khusus pembaca layar melebarkan halaman di layar sempit, dan dialog ikut terpotong.
- **"Pastikan Herd masih menyala" diganti.** Pengguna menjalankan aplikasi lewat `jalankan.bat`.

**Batasan yang diketahui:**

- Gemini dan Claude sungguhan belum diuji dengan key yang sah. Itu bagian dari tugas 5, setelah pengguna memasukkan key dan mengizinkannya.
- Aplikasi tidak bisa mengetahui apakah akun Gemini berada di tingkat gratis, jadi peringatannya selalu tampil.
- **Coba** dan **Tes koneksi** untuk provider online memakai sedikit kredit setiap kali ditekan.
- **Tes koneksi** hanya membuktikan satu model. Model lain di akun yang sama masih bisa ditolak.

## Struktur File

| File | Tanggung jawab |
|---|---|
| `app/Ai/{ErrorTranslator,TranslatedError}.php` | Pesan kesalahan dan tautan bantuannya |
| `app/Ai/ProviderDriver.php`, `app/Models/Provider.php` | Nama pendek dan halaman tagihan penyedia |
| `app/Ai/ModelProbe.php` | Satu pesan percobaan, dan memilih model untuk **Tes koneksi** |
| `app/Ai/ModelCatalog.php` | Mengambil daftar model, terpisah dari menyimpannya |
| `app/Http/Controllers/ConnectionController.php`, `app/Http/Requests/ConnectionRequest.php` | Menyambungkan penyedia dan mencoba model |
| `resources/js/lib/connect.js`, `resources/js/Components/ConnectWizard.vue` | Isi panduan dan dialog tiga langkah |

---

## Tugas 1: Pesan kesalahan yang jelas

**Files:**
- Modify: `app/Ai/ErrorTranslator.php`, `app/Ai/ProviderDriver.php`, `app/Ai/TranslatedError.php`, `app/Chat/ConversationPresenter.php`, `app/Chat/TurnRecorder.php`, `app/Models/Provider.php`, `resources/js/Components/MessageItem.vue`
- Test: `tests/Feature/FailedTurnTest.php`, `tests/Feature/ProviderSettingsTest.php`

**Interfaces:**
- Consumes: `ErrorTranslator::translate(Throwable $exception, Provider $provider, ?string $model = null): TranslatedError` dari tahap 1.
- Produces:
  - `TranslatedError::$helpUrl` (`?string`)
  - `ProviderDriver::billingUrl(): ?string` dan `Provider::billingUrl(): ?string`
  - `help_url` di setiap pesan gagal untuk halaman obrolan

- [ ] **Langkah 1: Tulis tes yang gagal**

**`tests/Feature/FailedTurnTest.php`** (ubah)

```diff
--- a/tests/Feature/FailedTurnTest.php
+++ b/tests/Feature/FailedTurnTest.php
@@ -96,8 +96,41 @@ public function test_coba_lagi_ditolak_kalau_giliran_terakhir_tidak_gagal(): voi
         $this->assertSame(2, ConversationMessage::query()->count());
     }
 
+    public function test_kredit_habis_disertai_tautan_ke_halaman_tagihan(): void
+    {
+        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'Your credit balance is too low to access the Anthropic API.']], 400)]);
+        $model = ProviderModel::factory()->for(Provider::factory()->cloud(ProviderDriver::Anthropic))->create();
+
+        $this->events($this->postJson('/turns', ['model_id' => $model->id, 'text' => 'Halo']));
+
+        $this->get('/c/'.Conversation::query()->sole()->id)->assertInertia(fn (AssertableInertia $page) => $page
+            ->where('messages.1.help_url', 'https://platform.claude.com/spending/billing')
+            ->where('messages.1.needs_settings', false));
+    }
+
+    public function test_tautan_tagihan_tidak_diberikan_untuk_alamat_lain(): void
+    {
+        Http::fake(['perantara.example/*' => Http::response(['error' => ['message' => 'Payment required']], 402)]);
+        $provider = Provider::factory()->cloud(ProviderDriver::Anthropic)->create(['url' => 'https://perantara.example/v1']);
+
+        $this->events($this->postJson('/turns', ['model_id' => ProviderModel::factory()->for($provider)->create()->id, 'text' => 'Halo']));
+
+        $this->get('/c/'.Conversation::query()->sole()->id)
+            ->assertInertia(fn (AssertableInertia $page) => $page->where('messages.1.help_url', null));
+    }
+
+    public function test_server_yang_penuh_di_tengah_aliran_disebut_sibuk(): void
+    {
+        Http::fake(['api.anthropic.com/*' => Http::response("event: error\ndata: {\"type\":\"error\",\"error\":{\"type\":\"overloaded_error\",\"message\":\"Overloaded\"}}\n\n")]);
+        $provider = Provider::factory()->cloud(ProviderDriver::Anthropic)->create(['name' => 'Claude']);
+
+        $events = $this->events($this->postJson('/turns', ['model_id' => ProviderModel::factory()->for($provider)->create()->id, 'text' => 'Halo']));
+
+        $this->assertSame(['type' => 'failed', 'message' => 'Server Claude sedang sibuk. Coba lagi sebentar lagi.'], end($events));
+    }
+
     /**
-     * @param  array<string, mixed>  $body
+     * @param  array<mixed>  $body
      */
     #[DataProvider('kesalahanPenyedia')]
     public function test_penyebab_error_dijelaskan(ProviderDriver $driver, int $status, array $body, string $expected): void
@@ -116,10 +149,17 @@ public static function kesalahanPenyedia(): array
         return [
             'API key salah' => [ProviderDriver::Anthropic, 401, ['error' => ['message' => 'invalid x-api-key']], 'API key untuk Penyedia ditolak'],
             'API key Gemini salah' => [ProviderDriver::Gemini, 400, ['error' => ['message' => 'API key not valid. Please pass a valid API key.', 'status' => 'INVALID_ARGUMENT']], 'API key untuk Penyedia ditolak'],
-            'kuota habis' => [ProviderDriver::OpenAi, 429, ['error' => ['code' => 'insufficient_quota', 'message' => 'quota']], 'Batas pemakaian Penyedia sudah tercapai'],
+            'API key Gemini yang baru dibuat' => [ProviderDriver::Gemini, 401, [['error' => ['message' => 'Request had invalid authentication credentials.', 'status' => 'UNAUTHENTICATED']]], 'butuh sekitar satu menit untuk aktif'],
+            'API key Gemini bocor' => [ProviderDriver::Gemini, 403, [['error' => ['message' => 'Your API key was reported as leaked.']]], 'API key untuk Penyedia ditolak'],
+            'kuota habis' => [ProviderDriver::OpenAi, 429, ['error' => ['code' => 'insufficient_quota', 'message' => 'quota']], 'Kredit atau batas biaya Penyedia habis'],
+            'kredit Claude habis' => [ProviderDriver::Anthropic, 400, ['error' => ['type' => 'invalid_request_error', 'message' => 'Your credit balance is too low to access the Anthropic API. Please go to Plans & Billing to upgrade or purchase credits.']], 'Kredit atau batas biaya Penyedia habis'],
+            'kredit Gemini habis' => [ProviderDriver::Gemini, 402, [['error' => ['message' => 'Prepay credits depleted.']]], 'Kredit atau batas biaya Penyedia habis'],
+            'terlalu banyak permintaan' => [ProviderDriver::Gemini, 429, [['error' => ['message' => 'Resource has been exhausted.', 'status' => 'RESOURCE_EXHAUSTED']]], 'Terlalu banyak permintaan ke Penyedia'],
+            'proyek ditolak' => [ProviderDriver::Gemini, 403, [['error' => ['message' => 'Your project has been denied access.', 'status' => 'PERMISSION_DENIED']]], 'Penyedia menolak akun atau proyek ini'],
             'model tidak ada' => [ProviderDriver::OpenAiCompatible, 404, ['error' => ['message' => 'model not found']], 'Model model-x tidak tersedia di Penyedia'],
             'obrolan terlalu panjang' => [ProviderDriver::OpenAiCompatible, 400, ['error' => ['message' => 'This model has a maximum context length of 4096 tokens']], 'terlalu panjang untuk model model-x'],
             'model tanpa alat' => [ProviderDriver::OpenAiCompatible, 404, ['error' => ['message' => 'No endpoints found that support tool use.']], 'Model model-x tidak bisa memakai alat'],
+            'server Claude sibuk' => [ProviderDriver::Anthropic, 529, ['error' => ['type' => 'overloaded_error', 'message' => 'Overloaded']], 'Server Penyedia sedang sibuk'],
             'server sibuk' => [ProviderDriver::OpenAiCompatible, 503, ['error' => ['message' => 'overloaded']], 'Server Penyedia sedang sibuk'],
             'lainnya' => [ProviderDriver::OpenAiCompatible, 500, ['error' => ['message' => 'boom']], 'Terjadi kesalahan saat menghubungi Penyedia'],
         ];
```

**`tests/Feature/ProviderSettingsTest.php`** (ubah)

```diff
--- a/tests/Feature/ProviderSettingsTest.php
+++ b/tests/Feature/ProviderSettingsTest.php
@@ -209,7 +209,7 @@ public function test_api_key_tidak_ditulis_ke_log(): void
         );
 
         $this->post("/settings/providers/{$provider->id}/test")
-            ->assertSessionHas('problem', 'API key untuk OpenAI ditolak. Periksa kembali di Pengaturan.');
+            ->assertSessionHas('problem', 'API key untuk OpenAI ditolak. Pastikan key-nya disalin utuh dan masih aktif.');
     }
 
     public function test_hanya_satu_model_bawaan(): void
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
php artisan test --compact tests/Feature/FailedTurnTest.php tests/Feature/ProviderSettingsTest.php
```

Hasil: 10 dari 43 tes gagal, karena pesan dan tautannya belum ada.

- [ ] **Langkah 3: Pesan dan tautan bantuan**

**`app/Ai/TranslatedError.php`** (ubah)

```diff
--- a/app/Ai/TranslatedError.php
+++ b/app/Ai/TranslatedError.php
@@ -6,6 +6,7 @@
 {
     /**
      * @param  bool  $needsSettings  benar kalau pengguna perlu membuka halaman pengaturan
+     * @param  ?string  $helpUrl  halaman tagihan penyedia, kalau masalahnya diselesaikan di sana
      */
-    public function __construct(public string $message, public bool $needsSettings = false) {}
+    public function __construct(public string $message, public bool $needsSettings = false, public ?string $helpUrl = null) {}
 }
```

**`app/Ai/ProviderDriver.php`** (ubah)

```diff
--- a/app/Ai/ProviderDriver.php
+++ b/app/Ai/ProviderDriver.php
@@ -29,6 +29,18 @@ public function defaultUrl(): ?string
         };
     }
 
+    /**
+     * Halaman tempat pengguna melihat kredit dan tagihannya.
+     */
+    public function billingUrl(): ?string
+    {
+        return match ($this) {
+            self::Anthropic => 'https://platform.claude.com/spending/billing',
+            self::Gemini => 'https://aistudio.google.com/billing',
+            self::OpenAi, self::OpenAiCompatible => null,
+        };
+    }
+
     public function requiresApiKey(): bool
     {
         return $this !== self::OpenAiCompatible;
```

**`app/Models/Provider.php`** (ubah)

```diff
--- a/app/Models/Provider.php
+++ b/app/Models/Provider.php
@@ -49,6 +49,14 @@ public function baseUrl(): string
         return rtrim($this->url ?: (string) $this->driver->defaultUrl(), '/');
     }
 
+    /**
+     * Alamat selain alamat resmi bisa milik perantara, yang tagihannya tidak ada di halaman penyedia.
+     */
+    public function billingUrl(): ?string
+    {
+        return $this->baseUrl() === $this->driver->defaultUrl() ? $this->driver->billingUrl() : null;
+    }
+
     /**
      * Benar kalau alamat ini menunjuk ke PC tempat aplikasi berjalan.
      */
```

**`app/Ai/ErrorTranslator.php`** (ubah)

```diff
--- a/app/Ai/ErrorTranslator.php
+++ b/app/Ai/ErrorTranslator.php
@@ -12,6 +12,7 @@
 use Laravel\Ai\Exceptions\ProviderConnectionException;
 use Laravel\Ai\Exceptions\ProviderOverloadedException;
 use Laravel\Ai\Exceptions\RateLimitedException;
+use Laravel\Ai\Exceptions\StreamErrorException;
 use Throwable;
 
 class ErrorTranslator
@@ -20,7 +21,7 @@ class ErrorTranslator
 
     private const NO_TOOLS = '/support tool use|does not support tools|tools? (is|are) not supported/i';
 
-    private const INVALID_KEY = '/api.?key not valid|API_KEY_INVALID/i';
+    private const INVALID_KEY = '/api.?key not valid|API_KEY_INVALID|reported as leaked|unregistered callers/i';
 
     /**
      * @param  bool  $interrupted  benar kalau sebagian jawaban sudah diterima sebelum gagal
@@ -29,21 +30,39 @@ public function translate(Throwable $exception, Provider $provider, ?string $mod
     {
         $status = $exception instanceof RequestException ? $exception->response->status() : null;
         $detail = $this->detail($exception);
+        // Penyedia juga bisa menolak setelah aliran jawabannya dimulai, tanpa status HTTP.
+        $streamError = $exception instanceof StreamErrorException ? (string) $exception->error?->type : '';
 
         return match (true) {
             $exception instanceof InvalidApiKeyException,
-            in_array($status, [401, 403], true),
+            $status === 401,
             preg_match(self::INVALID_KEY, $detail) === 1 => new TranslatedError(
-                "API key untuk {$provider->name} ditolak. Periksa kembali di Pengaturan.", needsSettings: true
+                "API key untuk {$provider->name} ditolak. Pastikan key-nya disalin utuh dan masih aktif.".(
+                    $provider->driver === ProviderDriver::Gemini ? ' Key yang baru dibuat bisa butuh sekitar satu menit untuk aktif.' : ''
+                ),
+                needsSettings: true,
             ),
 
             $exception instanceof InsufficientCreditsException,
+            $status === 402 => new TranslatedError(
+                "Kredit atau batas biaya {$provider->name} habis. Isi lagi, tunggu kredit berikutnya, atau ganti model.",
+                helpUrl: $provider->billingUrl(),
+            ),
+
             $exception instanceof RateLimitedException,
-            in_array($status, [402, 429], true) => new TranslatedError(
-                "Batas pemakaian {$provider->name} sudah tercapai. Coba lagi nanti atau ganti model."
+            $status === 429,
+            str_contains($streamError, 'rate_limit') => new TranslatedError(
+                "Terlalu banyak permintaan ke {$provider->name}, atau jatahnya habis untuk sementara. Tunggu sebentar atau ganti model."
+            ),
+
+            $status === 403 => new TranslatedError(
+                "{$provider->name} menolak akun atau proyek ini. Periksa tagihan dan verifikasinya di halaman penyedia.",
+                helpUrl: $provider->billingUrl(),
             ),
 
-            $exception instanceof ProviderOverloadedException => new TranslatedError(
+            $exception instanceof ProviderOverloadedException,
+            in_array($status, [503, 529], true),
+            str_contains($streamError, 'overloaded') => new TranslatedError(
                 "Server {$provider->name} sedang sibuk. Coba lagi sebentar lagi."
             ),
 
```

- [ ] **Langkah 4: Tampilkan di obrolan**

**`app/Chat/TurnRecorder.php`** (ubah)

```diff
--- a/app/Chat/TurnRecorder.php
+++ b/app/Chat/TurnRecorder.php
@@ -86,7 +86,7 @@ public function recordStopped(PendingTurn $turn, string $partial, TurnContext $c
      */
     public function recordFailed(PendingTurn $turn, string $partial, TranslatedError $error, TurnContext $context, ?string $lastMessageId): void
     {
-        $problem = ['error' => $error->message, 'needs_settings' => $error->needsSettings];
+        $problem = ['error' => $error->message, 'needs_settings' => $error->needsSettings, 'help_url' => $error->helpUrl];
 
         DB::transaction(function () use ($turn, $partial, $problem, $context, $lastMessageId): void {
             $this->proposals->cancelPending($turn->conversationId);
```

**`app/Chat/ConversationPresenter.php`** (ubah)

```diff
--- a/app/Chat/ConversationPresenter.php
+++ b/app/Chat/ConversationPresenter.php
@@ -44,6 +44,7 @@ public function messages(Conversation $conversation): array
                 },
                 'error' => $message->status === MessageStatus::Failed ? ($message->meta['error'] ?? null) : null,
                 'needs_settings' => $message->meta['needs_settings'] ?? false,
+                'help_url' => $message->meta['help_url'] ?? null,
                 'can_retry' => $message->is($last) && $message->status === MessageStatus::Failed && ! $this->proposals->hasRun($message->id),
                 'can_resume' => $message->is($last) && $this->proposals->canResume($message) && ProviderModel::thatAnswered($message->meta) !== null,
                 'attachments' => collect($message->attachments ?? [])
```

**`resources/js/Components/MessageItem.vue`** (ubah)

```diff
--- a/resources/js/Components/MessageItem.vue
+++ b/resources/js/Components/MessageItem.vue
@@ -57,8 +57,9 @@ const html = computed(() => (props.message.role === 'assistant' ? toSafeHtml(pro
 
         <div v-if="message.status === 'failed'" class="space-y-2 rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">
             <p>{{ message.error }}</p>
-            <div class="flex gap-2">
+            <div class="flex flex-wrap gap-2">
                 <button v-if="canRetry" type="button" class="button" @click="$emit('retry')">Coba lagi</button>
+                <a v-if="message.help_url" :href="message.help_url" target="_blank" rel="noopener noreferrer" class="button">Buka halaman tagihan</a>
                 <Link v-if="message.needs_settings" href="/settings" class="button">Buka Pengaturan</Link>
             </div>
         </div>
```

- [ ] **Langkah 5: Jalankan tes**

```powershell
vendor\bin\pint --dirty --format agent
php artisan test --compact
```

Hasil: 387 tes lulus.

- [ ] **Langkah 6: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --format=%an)" -c user.email="$(git log -1 --format=%ae)" commit -m "fix: pesan kesalahan penyedia membedakan key, kredit, dan akun" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 2: Tes koneksi yang benar-benar mencoba model

**Files:**
- Create: `app/Ai/ModelProbe.php`
- Modify: `app/Http/Controllers/ProviderController.php`, `app/Http/Middleware/HandleInertiaRequests.php`, `resources/js/Pages/Settings.vue`
- Test: `tests/Feature/ProviderSettingsTest.php`

**Interfaces:**
- Consumes: `TranslatedError::$helpUrl` dari tugas 1, `ProviderRegistry::register(Provider $provider): string`, dan `ModelCatalog::fetch(Provider $provider): array`.
- Produces:
  - `ModelProbe::try(ProviderModel $model): void`, yang melempar exception kalau gagal
  - `ModelProbe::candidate(Provider $provider): ?ProviderModel`
  - Properti halaman `problemUrl`

- [ ] **Langkah 1: Tulis tes yang gagal**

**`tests/Feature/ProviderSettingsTest.php`** (ubah)

```diff
--- a/tests/Feature/ProviderSettingsTest.php
+++ b/tests/Feature/ProviderSettingsTest.php
@@ -2,18 +2,24 @@
 
 namespace Tests\Feature;
 
+use App\Ai\ChatAgent;
 use App\Ai\ProviderDriver;
 use App\Models\Provider;
 use App\Models\ProviderModel;
+use GuzzleHttp\Promise\PromiseInterface;
 use Illuminate\Support\Facades\DB;
 use Illuminate\Support\Facades\Http;
 use Illuminate\Support\Facades\Log;
 use Inertia\Testing\AssertableInertia;
+use Laravel\Ai\Models\ConversationMessage;
 use PHPUnit\Framework\Attributes\DataProvider;
+use Tests\Concerns\RunsTurns;
 use Tests\TestCase;
 
 class ProviderSettingsTest extends TestCase
 {
+    use RunsTurns;
+
     public function test_api_key_disimpan_terenkripsi_dan_tidak_dikirim_ke_browser(): void
     {
         $this->post('/settings/providers', [
@@ -199,6 +205,95 @@ public function test_tes_koneksi_menjelaskan_server_yang_mati(): void
         );
     }
 
+    public function test_tes_koneksi_provider_lokal_tidak_mengirim_pesan(): void
+    {
+        $provider = ProviderModel::factory()->create()->provider;
+        Http::fake(['localhost:1234/v1/models' => Http::response(['data' => [['id' => 'qwen']]])]);
+
+        $this->post("/settings/providers/{$provider->id}/test")->assertSessionHas('notice', 'Terhubung ke LM Studio. 1 model ditemukan.');
+
+        Http::assertSentCount(1);
+    }
+
+    public function test_tes_koneksi_provider_online_mencoba_satu_model_tanpa_data_pengguna(): void
+    {
+        $provider = $this->claude(['claude-a', 'claude-b']);
+        $this->fakeClaude();
+
+        $this->post("/settings/providers/{$provider->id}/test")
+            ->assertSessionHas('notice', 'Terhubung ke Claude. 2 model ditemukan, dan claude-a menjawab.');
+
+        $request = $this->sent()->last();
+        $this->assertSame('claude-a', $request['model']);
+        $this->assertCount(1, $request['messages']);
+        $this->assertArrayNotHasKey('tools', $request->data());
+        $this->assertDatabaseEmpty('agent_conversations');
+    }
+
+    public function test_tes_koneksi_memakai_model_bawaan_lalu_model_yang_terakhir_menjawab(): void
+    {
+        $provider = $this->claude(['claude-a', 'claude-b', 'claude-c']);
+        $this->fakeClaude();
+        ConversationMessage::query()->create([
+            'id' => (string) str()->uuid7(), 'conversation_id' => $this->pendingTurn()->conversationId, 'agent' => ChatAgent::class, 'role' => 'assistant', 'content' => 'Halo',
+            'attachments' => [], 'steps' => [], 'usage' => [], 'meta' => ['provider' => $provider->sdkName(), 'model' => 'claude-c'], 'status' => 'completed',
+        ]);
+
+        $this->post("/settings/providers/{$provider->id}/test");
+        $this->assertSame('claude-c', $this->sent()->last()['model']);
+
+        $provider->models()->where('model', 'claude-b')->sole()->makeDefault();
+        $this->post("/settings/providers/{$provider->id}/test");
+        $this->assertSame('claude-b', $this->sent()->last()['model']);
+    }
+
+    public function test_tes_koneksi_gagal_kalau_kredit_habis_walaupun_daftar_model_berhasil(): void
+    {
+        $provider = $this->claude(['claude-a']);
+        $this->fakeClaude(Http::response(['error' => ['message' => 'Your credit balance is too low to access the Anthropic API.']], 400));
+
+        $this->post("/settings/providers/{$provider->id}/test")
+            ->assertSessionHas('problem', 'Kredit atau batas biaya Claude habis. Isi lagi, tunggu kredit berikutnya, atau ganti model.')
+            ->assertSessionHas('problem_url', 'https://platform.claude.com/spending/billing')
+            ->assertSessionMissing('notice');
+    }
+
+    public function test_tes_koneksi_tanpa_model_aktif_mengaku_belum_memeriksa_kredit(): void
+    {
+        $provider = $this->claude([]);
+        $this->fakeClaude();
+
+        $this->post("/settings/providers/{$provider->id}/test")->assertSessionHas(
+            'notice',
+            'Terhubung ke Claude. 2 model ditemukan. Kreditnya belum diperiksa karena belum ada model yang aktif di sini. Ambil daftar modelnya dulu.',
+        );
+    }
+
+    /**
+     * @param  list<string>  $models
+     */
+    private function claude(array $models): Provider
+    {
+        $provider = Provider::factory()->cloud(ProviderDriver::Anthropic)->create(['name' => 'Claude']);
+
+        foreach ($models as $model) {
+            ProviderModel::factory()->for($provider)->create(['model' => $model]);
+        }
+
+        return $provider;
+    }
+
+    private function fakeClaude(?PromiseInterface $answer = null): void
+    {
+        Http::fake([
+            'api.anthropic.com/v1/models*' => Http::response(['data' => [['id' => 'claude-a'], ['id' => 'claude-b']]]),
+            'api.anthropic.com/v1/messages' => $answer ?? Http::response([
+                'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-a', 'stop_reason' => 'end_turn',
+                'content' => [['type' => 'text', 'text' => 'Siap']], 'usage' => ['input_tokens' => 5, 'output_tokens' => 2],
+            ]),
+        ]);
+    }
+
     public function test_api_key_tidak_ditulis_ke_log(): void
     {
         $provider = Provider::factory()->cloud(ProviderDriver::OpenAi, 'sk-sangat-rahasia')->create();
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
php artisan test --compact tests/Feature/ProviderSettingsTest.php
```

Hasil: 4 dari 25 tes gagal, karena **Tes koneksi** masih hanya meminta daftar model.

- [ ] **Langkah 3: Pesan percobaan**

**`app/Ai/ModelProbe.php`** (baru)

```php
<?php

namespace App\Ai;

use App\Models\Provider;
use App\Models\ProviderModel;
use Laravel\Ai\Models\ConversationMessage;

use function Laravel\Ai\agent;

/**
 * Daftar model tetap bisa diambil walaupun kreditnya habis. Hanya pesan sungguhan yang membuktikan sebuah model bisa dipakai.
 */
class ModelProbe
{
    private const TIMEOUT = 60;

    public function __construct(private readonly ProviderRegistry $registry) {}

    /**
     * Kirim satu pesan pendek tanpa data pengguna. Kegagalannya dilempar sebagai exception.
     */
    public function try(ProviderModel $model): void
    {
        // PHP di Windows berhenti setelah 30 detik, padahal model yang berpikir bisa lebih lama.
        set_time_limit(180);

        agent(instructions: 'Jawab sesingkat mungkin.')->prompt(
            'Balas dengan satu kata: siap',
            provider: $this->registry->register($model->provider),
            model: $model->model,
            timeout: self::TIMEOUT,
        );
    }

    /**
     * Model yang paling mungkin dipakai pengguna: model bawaan, yang terakhir menjawab, lalu yang pertama aktif.
     */
    public function candidate(Provider $provider): ?ProviderModel
    {
        $enabled = $provider->models()->where('is_enabled', true)->get();

        $lastUsed = ConversationMessage::query()
            ->where('role', 'assistant')
            ->where('meta->provider', $provider->sdkName())
            ->orderByDesc('id')
            ->first()?->meta['model'] ?? null;

        return $enabled->firstWhere('is_default', true) ?? $enabled->firstWhere('model', $lastUsed) ?? $enabled->first();
    }
}
```

**`app/Http/Controllers/ProviderController.php`** (ubah)

```diff
--- a/app/Http/Controllers/ProviderController.php
+++ b/app/Http/Controllers/ProviderController.php
@@ -4,6 +4,7 @@
 
 use App\Ai\ErrorTranslator;
 use App\Ai\ModelCatalog;
+use App\Ai\ModelProbe;
 use App\Ai\ProviderDriver;
 use App\Http\Requests\ProviderRequest;
 use App\Models\Folder;
@@ -20,6 +21,7 @@ class ProviderController extends Controller
 {
     public function __construct(
         private readonly ModelCatalog $catalog,
+        private readonly ModelProbe $probe,
         private readonly ErrorTranslator $errors,
     ) {}
 
@@ -77,29 +79,50 @@ public function destroy(Provider $provider): RedirectResponse
 
     public function test(Provider $provider): RedirectResponse
     {
-        return $this->contact($provider, fn (): string => "Terhubung ke {$provider->name}. ".count($this->catalog->fetch($provider)).' model ditemukan.');
+        return $this->contact($provider, function () use ($provider): RedirectResponse {
+            $found = "Terhubung ke {$provider->name}. ".count($this->catalog->fetch($provider)).' model ditemukan';
+
+            if ($provider->is_local) {
+                return back()->with('notice', "{$found}.");
+            }
+
+            $model = $this->probe->candidate($provider);
+
+            if ($model === null) {
+                return back()->with('notice', "{$found}. Kreditnya belum diperiksa karena belum ada model yang aktif di sini. Ambil daftar modelnya dulu.");
+            }
+
+            return $this->contact($provider, function () use ($model, $found): RedirectResponse {
+                $this->probe->try($model);
+
+                return back()->with('notice', "{$found}, dan {$model->displayName()} menjawab.");
+            }, $model);
+        });
     }
 
     public function fetchModels(Provider $provider): RedirectResponse
     {
-        return $this->contact($provider, function () use ($provider): string {
+        return $this->contact($provider, function () use ($provider): RedirectResponse {
             ['added' => $added, 'marked' => $marked] = $this->catalog->sync($provider);
 
-            return "{$added} model baru ditambahkan.".($marked > 0 ? " {$marked} model lama ditandai bisa membaca gambar." : '');
+            return back()->with('notice', "{$added} model baru ditambahkan.".($marked > 0 ? " {$marked} model lama ditandai bisa membaca gambar." : ''));
         });
     }
 
     /**
-     * @param  Closure(): string  $action
+     * @param  Closure(): RedirectResponse  $action
+     * @param  ?ProviderModel  $model  model yang sedang dihubungi, supaya pesannya bisa menyebut namanya
      */
-    private function contact(Provider $provider, Closure $action): RedirectResponse
+    private function contact(Provider $provider, Closure $action, ?ProviderModel $model = null): RedirectResponse
     {
         try {
-            return back()->with('notice', $action());
+            return $action();
         } catch (Throwable $exception) {
-            $this->errors->log($exception, $provider);
+            $this->errors->log($exception, $provider, $model?->model);
+
+            $error = $this->errors->translate($exception, $provider, $model?->model);
 
-            return back()->with('problem', $this->errors->translate($exception, $provider)->message);
+            return back()->with(['problem' => $error->message, 'problem_url' => $error->helpUrl]);
         }
     }
 }
```

- [ ] **Langkah 4: Tautan tagihan di Pengaturan**

**`app/Http/Middleware/HandleInertiaRequests.php`** (ubah)

```diff
--- a/app/Http/Middleware/HandleInertiaRequests.php
+++ b/app/Http/Middleware/HandleInertiaRequests.php
@@ -18,6 +18,7 @@ public function share(Request $request): array
             ...parent::share($request),
             'notice' => fn () => $request->session()->get('notice'),
             'problem' => fn () => $request->session()->get('problem'),
+            'problemUrl' => fn () => $request->session()->get('problem_url'),
         ];
     }
 }
```

**`resources/js/Pages/Settings.vue`** (ubah)

```diff
--- a/resources/js/Pages/Settings.vue
+++ b/resources/js/Pages/Settings.vue
@@ -32,6 +32,7 @@ const isAdding = ref(props.providers.length === 0);
         </p>
         <p v-if="page.props.problem" class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">
             {{ page.props.problem }}
+            <a v-if="page.props.problemUrl" :href="page.props.problemUrl" target="_blank" rel="noopener noreferrer" class="font-medium underline">Buka halaman tagihan</a>
         </p>
 
         <section v-if="isAdding" class="rounded-xl border border-stone-200 bg-white p-5 dark:border-stone-800 dark:bg-stone-900">
```

- [ ] **Langkah 5: Jalankan tes**

```powershell
vendor\bin\pint --dirty --format agent
php artisan test --compact
```

Hasil: 392 tes lulus.

- [ ] **Langkah 6: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --format=%an)" -c user.email="$(git log -1 --format=%ae)" commit -m "feat: tes koneksi mencoba model provider online" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 3: Menyambungkan penyedia

**Files:**
- Create: `app/Http/Controllers/ConnectionController.php`, `app/Http/Requests/ConnectionRequest.php`
- Modify: `app/Ai/ModelCatalog.php`, `app/Ai/ProviderDriver.php`, `routes/web.php`
- Test: `tests/Feature/ConnectionTest.php`

**Interfaces:**
- Consumes: `ModelProbe::try()` dari tugas 2, `ErrorTranslator::log()` dan `translate()`, `ProviderModel::makeDefault(): void`.
- Produces:
  - `ProviderDriver::shortName(): string`
  - `ModelCatalog::store(Provider $provider, array $available): array`. `sync()` tetap ada dengan perilaku yang sama
  - `POST /settings/connections` dengan `driver` dan `api_key`: 201 `{models: [{id, model}]}`, atau 422 `{message, help_url}`
  - `POST /settings/models/{model}/try` dengan `make_default`: 200 `{name}`, atau 422 `{message, help_url}`

- [ ] **Langkah 1: Tulis tes yang gagal**

**`tests/Feature/ConnectionTest.php`** (baru)

```php
<?php

namespace Tests\Feature;

use App\Ai\ProviderDriver;
use App\Models\Provider;
use App\Models\ProviderModel;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class ConnectionTest extends TestCase
{
    public function test_key_yang_benar_menyimpan_penyedia_online_beserta_modelnya(): void
    {
        $lokal = ProviderModel::factory()->create(['is_default' => true]);
        $this->fakeGeminiModels();

        $response = $this->postJson('/settings/connections', ['driver' => 'gemini', 'api_key' => ' kunci-gemini '])->assertCreated();

        $provider = Provider::query()->where('driver', 'gemini')->sole();
        $this->assertSame(['Gemini', 'kunci-gemini', null, false, true], [$provider->name, $provider->api_key, $provider->url, $provider->is_local, $provider->is_active]);
        $this->assertStringNotContainsString('kunci-gemini', DB::table('providers')->where('id', $provider->id)->value('api_key'));
        $this->assertSame(['gemini-baru', 'gemini-lama'], array_column($response->json('models'), 'model'));
        $this->assertStringNotContainsString('kunci-gemini', $response->content());
        $this->assertDatabaseHas('provider_models', ['provider_id' => $provider->id, 'model' => 'gemini-suara-tts', 'is_enabled' => false]);
        $this->assertTrue($lokal->refresh()->is_default);
        Http::assertSentCount(1);
    }

    public function test_key_yang_ditolak_tidak_menyimpan_apa_pun_dan_tidak_masuk_log(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(['error' => ['message' => 'invalid x-api-key: sk-ant-salah']], 401)]);
        Log::shouldReceive('error')->once()->withArgs(
            fn (string $message, array $context): bool => ! str_contains(json_encode($context), 'sk-ant-salah')
        );

        $this->postJson('/settings/connections', ['driver' => 'anthropic', 'api_key' => 'sk-ant-salah'])
            ->assertUnprocessable()
            ->assertExactJson(['message' => 'API key untuk Claude ditolak. Pastikan key-nya disalin utuh dan masih aktif.', 'help_url' => null]);

        $this->assertDatabaseEmpty('providers');
    }

    public function test_akun_yang_ditolak_mendapat_tautan_ke_halaman_tagihan(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['error' => ['message' => 'Your project has been denied access.']], 403)]);

        $this->postJson('/settings/connections', ['driver' => 'gemini', 'api_key' => 'kunci'])
            ->assertUnprocessable()
            ->assertJson(['help_url' => 'https://aistudio.google.com/billing']);
    }

    public function test_key_tanpa_model_obrolan_tidak_disimpan(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['models' => []])]);

        $this->postJson('/settings/connections', ['driver' => 'gemini', 'api_key' => 'kunci'])
            ->assertUnprocessable()
            ->assertJson(['message' => 'Key-nya diterima, tetapi Gemini tidak memberikan model obrolan untuk akun ini.']);

        $this->assertDatabaseEmpty('providers');
    }

    public function test_penyedia_yang_sudah_ada_tidak_dibuat_dua_kali(): void
    {
        Provider::factory()->cloud(ProviderDriver::Anthropic, 'kunci-lama')->create();

        $this->postJson('/settings/connections', ['driver' => 'anthropic', 'api_key' => 'kunci-baru'])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Claude sudah ada di Pengaturan. Ganti key-nya lewat tombol Ubah.');

        $this->assertSame('kunci-lama', Provider::query()->sole()->api_key);
        Http::assertNothingSent();
    }

    public function test_isian_yang_tidak_sah_ditolak_tanpa_menghubungi_penyedia(): void
    {
        $this->postJson('/settings/connections', ['driver' => 'openai', 'api_key' => 'kunci'])->assertJsonValidationErrors('driver');
        $this->postJson('/settings/connections', ['driver' => 'gemini'])->assertJsonPath('message', 'Tempel API key-nya dulu.');
        $this->postJson('/settings/connections', ['driver' => 'gemini', 'api_key' => "kunci\r\nX-Lain: 1"])
            ->assertJsonPath('message', 'API key tidak boleh berisi spasi atau baris baru.');

        Http::assertNothingSent();
    }

    public function test_mencoba_model_mengirim_pesan_tanpa_menyimpannya_di_google(): void
    {
        $lama = ProviderModel::factory()->create(['is_default' => true]);
        $model = $this->geminiModel();
        $this->fakeGeminiAnswer();

        $this->postJson("/settings/models/{$model->id}/try")->assertOk()->assertExactJson(['name' => 'gemini-baru']);

        Http::assertSent(fn (Request $request): bool => $request['store'] === false && $request['model'] === 'gemini-baru' && ! isset($request['tools']));
        $this->assertTrue($lama->refresh()->is_default);
        $this->assertDatabaseEmpty('agent_conversations');
    }

    public function test_model_yang_berhasil_bisa_dijadikan_bawaan(): void
    {
        $lama = ProviderModel::factory()->create(['is_default' => true]);
        $model = $this->geminiModel();
        $this->fakeGeminiAnswer();

        $this->postJson("/settings/models/{$model->id}/try", ['make_default' => true])->assertOk();

        $this->assertTrue($model->refresh()->is_default);
        $this->assertFalse($lama->refresh()->is_default);
    }

    public function test_model_yang_gagal_dijelaskan_dan_tidak_dijadikan_bawaan(): void
    {
        $lama = ProviderModel::factory()->create(['is_default' => true]);
        $model = $this->geminiModel();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([['error' => ['message' => 'Prepay credits depleted.']]], 402)]);

        $this->postJson("/settings/models/{$model->id}/try", ['make_default' => true])
            ->assertUnprocessable()
            ->assertExactJson([
                'message' => 'Kredit atau batas biaya Gemini habis. Isi lagi, tunggu kredit berikutnya, atau ganti model.',
                'help_url' => 'https://aistudio.google.com/billing',
            ]);

        $this->assertTrue($lama->refresh()->is_default);
    }

    private function geminiModel(): ProviderModel
    {
        return ProviderModel::factory()
            ->for(Provider::factory()->cloud(ProviderDriver::Gemini)->state(['name' => 'Gemini']))
            ->create(['model' => 'gemini-baru']);
    }

    private function fakeGeminiModels(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['models' => array_map(
            fn (string $name): array => ['name' => "models/{$name}", 'supportedGenerationMethods' => ['generateContent']],
            ['gemini-baru', 'gemini-suara-tts', 'gemini-lama'],
        )])]);
    }

    private function fakeGeminiAnswer(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'id' => 'int_1', 'model' => 'gemini-baru', 'status' => 'completed',
            'steps' => [['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'Siap']]]],
        ])]);
    }
}
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
php artisan test --compact tests/Feature/ConnectionTest.php
```

Hasil: semua 9 tes gagal, karena alamatnya belum ada.

- [ ] **Langkah 3: Nama pendek, dan daftar model yang bisa disimpan terpisah**

**`app/Ai/ProviderDriver.php`** (ubah)

```diff
--- a/app/Ai/ProviderDriver.php
+++ b/app/Ai/ProviderDriver.php
@@ -19,6 +19,16 @@ public function label(): string
         };
     }
 
+    public function shortName(): string
+    {
+        return match ($this) {
+            self::Anthropic => 'Claude',
+            self::Gemini => 'Gemini',
+            self::OpenAi => 'OpenAI',
+            self::OpenAiCompatible => 'OpenAI-compatible',
+        };
+    }
+
     public function defaultUrl(): ?string
     {
         return match ($this) {
```

**`app/Ai/ModelCatalog.php`** (ubah)

```diff
--- a/app/Ai/ModelCatalog.php
+++ b/app/Ai/ModelCatalog.php
@@ -27,15 +27,24 @@ public function fetch(Provider $provider): array
         };
     }
 
+    /**
+     * @return array{added: int, marked: int}
+     */
+    public function sync(Provider $provider): array
+    {
+        return $this->store($provider, $this->fetch($provider));
+    }
+
     /**
      * Simpan model yang belum ada. Pada model lama, dukungan gambar hanya bisa bertambah,
      * dan dukungan alat hanya diisi kalau belum diketahui.
      *
+     * @param  list<array{model: string, supports_images: ?bool, supports_tools: ?bool}>  $available
      * @return array{added: int, marked: int} jumlah model baru, dan jumlah model lama yang ditandai bisa membaca gambar
      */
-    public function sync(Provider $provider): array
+    public function store(Provider $provider, array $available): array
     {
-        $available = collect($this->fetch($provider));
+        $available = collect($available);
         $new = $available->whereNotIn('model', $provider->models()->pluck('model'));
 
         // Disimpan dengan satu perintah. SQLite menulis ke disk pada setiap perintah,
```

- [ ] **Langkah 4: Pemeriksaan isian, controller, dan rute**

**`app/Http/Requests/ConnectionRequest.php`** (baru)

```php
<?php

namespace App\Http\Requests;

use App\Ai\ProviderDriver;
use App\Models\Provider;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ConnectionRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'driver' => [
                'bail',
                'required',
                Rule::enum(ProviderDriver::class)->only([ProviderDriver::Gemini, ProviderDriver::Anthropic]),
                function (string $attribute, string $value, Closure $fail): void {
                    if (Provider::query()->where('driver', $value)->exists()) {
                        $fail(ProviderDriver::from($value)->shortName().' sudah ada di Pengaturan. Ganti key-nya lewat tombol Ubah.');
                    }
                },
            ],
            // Baris baru di dalam key akan menambah header lain ke permintaannya.
            'api_key' => ['bail', 'required', 'string', 'max:1000', 'regex:/^[\x21-\x7E]+$/D'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'driver.required' => 'Pilih penyedia yang akan dihubungkan.',
            'driver.enum' => 'Penyedia ini belum punya panduan. Pakai Tambah provider.',
            'api_key.required' => 'Tempel API key-nya dulu.',
            'api_key.regex' => 'API key tidak boleh berisi spasi atau baris baru.',
        ];
    }
}
```

**`app/Http/Controllers/ConnectionController.php`** (baru)

```php
<?php

namespace App\Http\Controllers;

use App\Ai\ErrorTranslator;
use App\Ai\ModelCatalog;
use App\Ai\ModelProbe;
use App\Ai\ProviderDriver;
use App\Http\Requests\ConnectionRequest;
use App\Models\Provider;
use App\Models\ProviderModel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Throwable;

class ConnectionController extends Controller
{
    public function __construct(
        private readonly ModelCatalog $catalog,
        private readonly ModelProbe $probe,
        private readonly ErrorTranslator $errors,
    ) {}

    /**
     * Sambungkan penyedia. Key-nya diperiksa dulu, jadi key yang ditolak tidak pernah tersimpan.
     */
    public function store(ConnectionRequest $request): JsonResponse
    {
        $driver = $request->enum('driver', ProviderDriver::class);
        $provider = new Provider([
            'name' => $driver->shortName(),
            'driver' => $driver,
            'api_key' => $request->validated('api_key'),
            'is_active' => true,
            'is_local' => false,
        ]);

        try {
            $available = $this->catalog->fetch($provider);
        } catch (Throwable $exception) {
            return $this->failed($exception, $provider);
        }

        if ($available === []) {
            return response()->json([
                'message' => "Key-nya diterima, tetapi {$provider->name} tidak memberikan model obrolan untuk akun ini.",
                'help_url' => $provider->billingUrl(),
            ], 422);
        }

        DB::transaction(function () use ($provider, $available): void {
            $provider->save();
            $this->catalog->store($provider, $available);
        });

        return response()->json([
            // Urutan dari penyedia dipertahankan, karena biasanya model terbaru ada di atas.
            'models' => $provider->models()->where('is_enabled', true)->reorder('id')->get()
                ->map(fn (ProviderModel $model): array => $model->only(['id', 'model'])),
        ], 201);
    }

    public function try(Request $request, ProviderModel $model): JsonResponse
    {
        try {
            $this->probe->try($model);
        } catch (Throwable $exception) {
            return $this->failed($exception, $model->provider, $model->model);
        }

        if ($request->boolean('make_default')) {
            $model->makeDefault();
        }

        return response()->json(['name' => $model->displayName()]);
    }

    private function failed(Throwable $exception, Provider $provider, ?string $model = null): JsonResponse
    {
        $this->errors->log($exception, $provider, $model);

        $error = $this->errors->translate($exception, $provider, $model);

        return response()->json(['message' => $error->message, 'help_url' => $error->helpUrl], 422);
    }
}
```

**`routes/web.php`** (ubah)

```diff
--- a/routes/web.php
+++ b/routes/web.php
@@ -3,6 +3,7 @@
 use App\Http\Controllers\ChatController;
 use App\Http\Controllers\CommandAccessController;
 use App\Http\Controllers\CommandController;
+use App\Http\Controllers\ConnectionController;
 use App\Http\Controllers\FilePlanController;
 use App\Http\Controllers\FolderController;
 use App\Http\Controllers\MemoryChangeController;
@@ -55,6 +56,8 @@
 
 Route::prefix('settings')->group(function () {
     Route::get('/', [ProviderController::class, 'index'])->name('settings');
+    Route::post('/connections', [ConnectionController::class, 'store'])->name('connections.store');
+    Route::post('/models/{model}/try', [ConnectionController::class, 'try'])->name('models.try');
     Route::post('/providers', [ProviderController::class, 'store'])->name('providers.store');
     Route::patch('/providers/{provider}', [ProviderController::class, 'update'])->name('providers.update');
     Route::delete('/providers/{provider}', [ProviderController::class, 'destroy'])->name('providers.destroy');
```

- [ ] **Langkah 5: Jalankan tes**

```powershell
vendor\bin\pint --dirty --format agent
php artisan test --compact
```

Hasil: 401 tes lulus.

- [ ] **Langkah 6: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --format=%an)" -c user.email="$(git log -1 --format=%ae)" commit -m "feat: menyambungkan Gemini dan Claude setelah key-nya diperiksa" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 4: Panduan tiga langkah

**Files:**
- Create: `resources/js/Components/ConnectWizard.vue`, `resources/js/lib/connect.js`
- Modify: `resources/js/Components/ProviderCard.vue`, `resources/js/Pages/Settings.vue`, `resources/js/lib/http.js`
- Test: `resources/js/lib/connect.test.js`, `resources/js/lib/http.test.js`

**Interfaces:**
- Consumes: kedua alamat dari tugas 3, dan `post(url, body)` di `resources/js/lib/http.js`.
- Produces:
  - `GUIDES` dan `availableGuides(providers)` di `resources/js/lib/connect.js`
  - `RequestFailed.helpUrl` di `resources/js/lib/http.js`
  - `ConnectWizard.vue` (`guide`; `close`)

- [ ] **Langkah 1: Tulis tes yang gagal**

**`resources/js/lib/connect.test.js`** (baru)

```js
import { describe, expect, it } from 'vitest';
import { availableGuides } from './connect';

describe('availableGuides', () => {
    it('menawarkan Gemini dan Claude kalau keduanya belum ada', () => {
        expect(availableGuides([{ driver: 'openai-compatible' }]).map(({ name }) => name)).toEqual(['Gemini', 'Claude']);
    });

    it('tidak menawarkan penyedia yang sudah ada', () => {
        expect(availableGuides([{ driver: 'anthropic' }]).map(({ name }) => name)).toEqual(['Gemini']);
        expect(availableGuides([{ driver: 'anthropic' }, { driver: 'gemini' }])).toEqual([]);
    });
});
```

**`resources/js/lib/http.test.js`** (baru)

```js
import { afterEach, expect, it, vi } from 'vitest';
import { post } from './http';

afterEach(() => vi.unstubAllGlobals());

it('membawa pesan dan tautan bantuan dari aplikasi', async () => {
    vi.stubGlobal('fetch', async () => Response.json({ message: 'Kredit habis.', help_url: 'https://contoh.test/tagihan' }, { status: 422 }));

    await expect(post('/coba')).rejects.toMatchObject({ message: 'Kredit habis.', helpUrl: 'https://contoh.test/tagihan' });
});

it('tidak membawa tautan kalau penyebabnya bukan dari penyedia', async () => {
    vi.stubGlobal('fetch', async () => Response.json({ message: 'rincian teknis', help_url: 'https://contoh.test' }, { status: 500 }));

    await expect(post('/coba')).rejects.toMatchObject({ message: 'Terjadi kesalahan di aplikasi. Rinciannya ada di log.', helpUrl: null });
});

it('menyebut jendela Chatbot saat aplikasinya mati', async () => {
    vi.stubGlobal('fetch', async () => {
        throw new TypeError('Failed to fetch');
    });

    await expect(post('/coba')).rejects.toThrow('Pastikan jendela Chatbot masih terbuka.');
});
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
npm test
```

Hasil: 3 tes dan 1 berkas tes gagal, karena `./connect` belum ada dan `http.js` belum membawa tautan.

- [ ] **Langkah 3: Isi panduan dan tautan bantuan**

**`resources/js/lib/connect.js`** (baru)

```js
/** Panduan untuk penyedia yang bisa disambungkan langkah demi langkah. */
export const GUIDES = [
    {
        driver: 'gemini',
        name: 'Gemini',
        keyPage: 'Google AI Studio',
        keyUrl: 'https://aistudio.google.com/apikey',
        credit: 'Langganan Google AI Pro dan Ultra memuat kredit API bulanan. Kredit itu harus diklaim dulu di Google AI Studio.',
        creditUrl: 'https://aistudio.google.com/docs/google-ai-plans',
        warning: 'Di tingkat gratis, Google memakai isi percakapan untuk mengembangkan produknya. Jangan kirim hal pribadi kalau tagihannya belum aktif.',
    },
    {
        driver: 'anthropic',
        name: 'Claude',
        keyPage: 'Claude Console',
        keyUrl: 'https://platform.claude.com/settings/keys',
        credit: 'Langganan Max dan Ultra memuat kredit API bulanan yang harus diklaim dulu. Langganan Pro tidak memuatnya, jadi kreditnya dibeli terpisah.',
        creditUrl: 'https://platform.claude.com/docs/en/about-claude/api-credits-for-subscribers',
        warning: '',
    },
];

export function availableGuides(providers) {
    return GUIDES.filter((guide) => !providers.some(({ driver }) => driver === guide.driver));
}
```

**`resources/js/lib/http.js`** (ubah)

```diff
--- a/resources/js/lib/http.js
+++ b/resources/js/lib/http.js
@@ -1,5 +1,10 @@
 /** Kesalahan yang pesannya boleh ditampilkan langsung kepada pengguna. */
-export class RequestFailed extends Error {}
+export class RequestFailed extends Error {
+    constructor(message, helpUrl = null) {
+        super(message);
+        this.helpUrl = helpUrl;
+    }
+}
 
 function xsrfToken() {
     const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);
@@ -36,7 +41,7 @@ async function send(url, options) {
             throw error;
         }
 
-        throw new RequestFailed('Tidak bisa terhubung ke aplikasi. Pastikan Herd masih menyala.');
+        throw new RequestFailed('Tidak bisa terhubung ke aplikasi. Pastikan jendela Chatbot masih terbuka.');
     }
 
     if (response.ok) {
@@ -49,7 +54,9 @@ async function send(url, options) {
 
     const problem = await response.json().catch(() => null);
 
-    throw new RequestFailed(
-        response.status === 422 && problem?.message ? problem.message : 'Terjadi kesalahan di aplikasi. Rinciannya ada di log.',
-    );
+    if (response.status === 422 && problem?.message) {
+        throw new RequestFailed(problem.message, problem.help_url ?? null);
+    }
+
+    throw new RequestFailed('Terjadi kesalahan di aplikasi. Rinciannya ada di log.');
 }
```

- [ ] **Langkah 4: Dialog dan tombolnya**

**`resources/js/Components/ConnectWizard.vue`** (baru)

```vue
<script setup>
import { Link, router } from '@inertiajs/vue3';
import { nextTick, onMounted, ref, useId, useTemplateRef } from 'vue';
import { post } from '../lib/http';

const props = defineProps({
    guide: { type: Object, required: true },
});

const emit = defineEmits(['close']);

const id = useId();
const dialog = useTemplateRef('dialog');
const heading = useTemplateRef('heading');

const step = ref(1);
const apiKey = ref('');
const models = ref([]);
const chosen = ref('');
const makeDefault = ref(false);
const isWorking = ref(false);
const problem = ref(null);
const answeredBy = ref('');

async function goTo(next) {
    step.value = next;
    problem.value = null;
    await nextTick();
    // Pembaca layar mengumumkan langkah barunya.
    heading.value.focus();
}

async function send(action) {
    isWorking.value = true;
    problem.value = null;

    try {
        await action();
    } catch (error) {
        problem.value = { message: error.message, helpUrl: error.helpUrl ?? null };
    } finally {
        isWorking.value = false;
    }
}

function connect() {
    return send(async () => {
        const response = await post('/settings/connections', { driver: props.guide.driver, api_key: apiKey.value.trim() });

        models.value = (await response.json()).models;
        apiKey.value = '';
        await goTo(3);
    });
}

function tryModel() {
    return send(async () => {
        answeredBy.value = '';
        const response = await post(`/settings/models/${chosen.value}/try`, { make_default: makeDefault.value });

        answeredBy.value = (await response.json()).name;
    });
}

/** Provider baru muncul di Pengaturan setelah dialog ditutup. */
function close() {
    if (step.value === 3) {
        router.reload();
    }

    emit('close');
}

function keepOpenWhileWorking(event) {
    if (isWorking.value) {
        event.preventDefault();
    }
}

onMounted(() => dialog.value.showModal());
</script>

<template>
    <dialog
        ref="dialog"
        closedby="closerequest"
        class="m-auto w-[calc(100%-2rem)] max-w-lg rounded-2xl border border-stone-200 bg-white p-0 text-stone-900 shadow-xl backdrop:bg-stone-950/60 dark:border-stone-800 dark:bg-stone-900 dark:text-stone-100"
        :aria-labelledby="`${id}-judul`"
        @cancel="keepOpenWhileWorking"
        @close="close"
    >
        <div class="space-y-5 p-6">
            <header>
                <p class="text-sm text-stone-600 dark:text-stone-400">Langkah {{ step }} dari 3</p>
                <h2 :id="`${id}-judul`" ref="heading" tabindex="-1" class="font-semibold outline-none">
                    {{ step === 1 ? `Buat API key ${guide.name}` : step === 2 ? 'Tempel API key' : 'Pilih model dan coba' }}
                </h2>
            </header>

            <div v-if="step === 1" class="space-y-4 text-sm">
                <p>Buka {{ guide.keyPage }}, masuk dengan akun Anda, lalu buat API key baru dan salin.</p>
                <a :href="guide.keyUrl" target="_blank" rel="noopener noreferrer" class="button inline-block">Buka {{ guide.keyPage }}</a>
                <p>
                    {{ guide.credit }}
                    <a :href="guide.creditUrl" target="_blank" rel="noopener noreferrer" class="underline">Cara klaim kredit</a>
                </p>
                <p v-if="guide.warning" class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200">{{ guide.warning }}</p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="button" @click="dialog.close()">Batal</button>
                    <button type="button" class="button button-primary" @click="goTo(2)">Key sudah disalin</button>
                </div>
            </div>

            <form v-else-if="step === 2" class="space-y-4 text-sm" @submit.prevent="connect">
                <label class="block space-y-1">
                    <span class="font-medium">API key {{ guide.name }}</span>
                    <input v-model="apiKey" type="password" class="field" autocomplete="off" spellcheck="false" :disabled="isWorking" />
                </label>
                <p class="text-stone-600 dark:text-stone-400">Key disimpan terenkripsi di PC ini, dan hanya dikirim ke {{ guide.name }}.</p>
                <div class="flex justify-end gap-2">
                    <button type="button" class="button" :disabled="isWorking" @click="goTo(1)">Kembali</button>
                    <button class="button button-primary" :disabled="isWorking || !apiKey.trim()">{{ isWorking ? 'Memeriksa key…' : 'Periksa dan simpan' }}</button>
                </div>
            </form>

            <form v-else class="space-y-4 text-sm" @submit.prevent="tryModel">
                <p>Key tersimpan, dan {{ models.length }} model siap dipilih. Kirim satu pesan pendek untuk memastikan kreditnya juga aktif. Ini memakai sedikit kredit.</p>
                <label class="block space-y-1">
                    <span class="font-medium">Model</span>
                    <select v-model="chosen" class="field" :disabled="isWorking" @change="answeredBy = ''">
                        <option value="" disabled>Pilih model</option>
                        <option v-for="model in models" :key="model.id" :value="model.id">{{ model.model }}</option>
                    </select>
                </label>
                <label class="flex items-start gap-2">
                    <!-- Pilihannya baru berlaku saat model dicoba, jadi hasil sebelumnya tidak boleh terlihat masih berlaku. -->
                    <input v-model="makeDefault" type="checkbox" class="mt-1" :disabled="isWorking" @change="answeredBy = ''" />
                    <span>
                        Jadikan model bawaan
                        <span class="block text-stone-600 dark:text-stone-400">Obrolan baru akan dikirim ke {{ guide.name }}, kecuali Anda memilih model lain.</span>
                    </span>
                </label>
                <p v-if="answeredBy" class="rounded-lg border border-teal-300 bg-teal-50 p-3 text-teal-900 dark:border-teal-900 dark:bg-teal-950 dark:text-teal-200" role="status">Siap dipakai. {{ answeredBy }} sudah menjawab.</p>
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" class="button" :disabled="isWorking" @click="dialog.close()">{{ answeredBy ? 'Selesai' : 'Tutup' }}</button>
                    <Link v-if="answeredBy" href="/" class="button">Mulai mengobrol</Link>
                    <button class="button button-primary" :disabled="isWorking || chosen === ''">{{ isWorking ? 'Menunggu jawaban…' : answeredBy ? 'Coba lagi' : 'Coba' }}</button>
                </div>
            </form>

            <p v-if="problem" class="rounded-lg border border-red-300 bg-red-50 p-3 text-sm text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">
                {{ problem.message }}
                <a v-if="problem.helpUrl" :href="problem.helpUrl" target="_blank" rel="noopener noreferrer" class="font-medium underline">Buka halaman tagihan</a>
            </p>
        </div>
    </dialog>
</template>
```

**`resources/js/Pages/Settings.vue`** (ubah)

```diff
--- a/resources/js/Pages/Settings.vue
+++ b/resources/js/Pages/Settings.vue
@@ -1,9 +1,11 @@
 <script setup>
 import { Head, Link, usePage } from '@inertiajs/vue3';
-import { ref } from 'vue';
+import { computed, ref } from 'vue';
 import ComputerAccess from '../Components/ComputerAccess.vue';
+import ConnectWizard from '../Components/ConnectWizard.vue';
 import ProviderCard from '../Components/ProviderCard.vue';
 import ProviderForm from '../Components/ProviderForm.vue';
+import { availableGuides } from '../lib/connect';
 
 const props = defineProps({
     providers: { type: Array, required: true },
@@ -15,6 +17,8 @@ const props = defineProps({
 
 const page = usePage();
 const isAdding = ref(props.providers.length === 0);
+const connecting = ref(null);
+const guides = computed(() => availableGuides(props.providers));
 </script>
 
 <template>
@@ -35,6 +39,15 @@ const isAdding = ref(props.providers.length === 0);
             <a v-if="page.props.problemUrl" :href="page.props.problemUrl" target="_blank" rel="noopener noreferrer" class="font-medium underline">Buka halaman tagihan</a>
         </p>
 
+        <section v-if="guides.length" class="flex flex-wrap items-center gap-3 rounded-xl border border-stone-200 bg-white p-5 dark:border-stone-800 dark:bg-stone-900" aria-labelledby="judul-hubungkan">
+            <div class="min-w-60 flex-1">
+                <h2 id="judul-hubungkan" class="font-semibold">Pakai model online</h2>
+                <p class="text-sm text-stone-600 dark:text-stone-400">Panduan tiga langkah, dari membuat API key sampai model menjawab.</p>
+            </div>
+            <button v-for="guide in guides" :key="guide.driver" type="button" class="button" @click="connecting = guide">Hubungkan {{ guide.name }}</button>
+        </section>
+        <ConnectWizard v-if="connecting" :guide="connecting" @close="connecting = null" />
+
         <section v-if="isAdding" class="rounded-xl border border-stone-200 bg-white p-5 dark:border-stone-800 dark:bg-stone-900">
             <ProviderForm :drivers="drivers" @saved="isAdding = false" @cancel="isAdding = false" />
         </section>
```

**`resources/js/Components/ProviderCard.vue`** (ubah)

```diff
--- a/resources/js/Components/ProviderCard.vue
+++ b/resources/js/Components/ProviderCard.vue
@@ -77,7 +77,7 @@ const loading = computed(() => {
 
         <input v-if="provider.models.length > 10" v-model="search" type="search" class="field" placeholder="Cari model…" aria-label="Cari model" />
 
-        <div v-if="provider.models.length" class="max-h-96 overflow-auto">
+        <div v-if="provider.models.length" class="relative max-h-96 overflow-auto">
             <table class="w-full text-left text-sm">
                 <thead class="text-stone-500">
                     <tr>
```

- [ ] **Langkah 5: Jalankan tes dan build**

```powershell
php artisan test --compact
npm test
npm run build
```

Hasil: 401 tes PHP lulus, 80 tes JavaScript lulus, dan build berhasil.

- [ ] **Langkah 6: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --format=%an)" -c user.email="$(git log -1 --format=%ae)" commit -m "feat: panduan menghubungkan Gemini dan Claude" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 5: Uji langsung dan kriteria selesai

**Files:**
- Modify: hanya kalau uji ini menemukan cacat. Setiap perbaikan diawali tes yang gagal.

**Interfaces:**
- Consumes: seluruh aplikasi.
- Produces: bukti untuk delapan kriteria berhasil di spesifikasi.

Langkah 2 sampai 4 memakai database terpisah, port terpisah, dan penyedia tiruan. Matikan hanya program yang dinyalakan untuk uji ini. Key sungguhan tidak pernah diminta di obrolan.

- [ ] **Langkah 1: Semua tes otomatis (kriteria 7)**

```powershell
php artisan test --compact
npm test
vendor\bin\pint --format agent
npm run build
git status --short
```

Hasil: 401 tes PHP lulus, 80 tes JavaScript lulus, Pint tidak mengubah apa pun, build berhasil, dan `git status` hanya menampilkan `tmp/`.

- [ ] **Langkah 2: Key yang salah (kriteria 1)**

Tempel key karangan di **Hubungkan Gemini** dan **Hubungkan Claude**, dengan alamat resmi. Alasannya tampil di dialog, key tetap di kolomnya, dan tabel `providers` tidak bertambah.

- [ ] **Langkah 3: Key yang benar dan kredit habis (kriteria 2, 3, 4, dan 5)**

Arahkan `ProviderDriver::defaultUrl()` di salinan sementara ke penyedia tiruan. Sambungkan keduanya, buat tiruannya menjawab "kredit habis", lalu tekan **Coba**, **Tes koneksi**, dan kirim pesan di obrolan. Ketiganya menampilkan pesan kredit habis dengan tautan tagihan. Pulihkan tiruannya, dan ketiganya berhasil. Model bawaan hanya berubah saat dicentang. Key tidak ada di halaman maupun di log.

- [ ] **Langkah 4: Provider lokal dan formulir lama (kriteria 6)**

**Tes koneksi** di LM Studio hanya meminta daftar model. Tambah, ubah, dan hapus sebuah provider lewat **Tambah provider** seperti sebelumnya.

- [ ] **Langkah 5: Aplikasi pengguna**

Buka `http://localhost:8000` dan `http://localhost:8000/settings`. Keduanya terbuka, kedua tombol **Hubungkan** tampil, percakapan lama masih ada, dan `storage/logs/laravel.log` tidak punya kesalahan baru. Jangan menekan **Coba** atau **Tes koneksi** untuk provider online di sini.

- [ ] **Langkah 6: Laporkan, lalu minta pengguna menyambungkan akunnya**

Tulis hasil setiap kriteria apa adanya. Minta pengguna menyambungkan Gemini dan Claude sendiri di halaman Pengaturan. Setelah itu pakai superpowers:finishing-a-development-branch untuk menentukan cara menggabungkan cabang `tahap-6-hubungkan-gemini-claude`.

- [ ] **Langkah 7: Uji dengan model sungguhan (kriteria 8)**

Hanya setelah pengguna mengizinkan, karena langkah ini memakai kreditnya. Dengan setiap penyedia, di percakapan baru dan dengan file tiruan: mengobrol, menyimpan dan memakai satu ingatan tiruan, membaca satu file, mengajukan satu rencana file yang dibatalkan, dan memakai satu jurus tiruan. Hapus data tiruannya setelah selesai, dan laporkan perkiraan jumlah permintaannya.
