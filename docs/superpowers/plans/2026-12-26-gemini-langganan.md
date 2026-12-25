# Gemini Langganan (Tahap 8) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Pengguna bisa mengobrol dengan Gemini memakai langganan Google AI Plus-nya, tanpa API key, dengan ingatan, file, perintah, dan jurus yang bekerja seperti di model online lain, dan melihat sisa jatahnya.

**Architecture:** Bagian yang sama untuk semua program resmi dipindahkan dari `app/Claude` ke `app/Programs`. `app/Antigravity` menjalankan `agy acp` sebagai proses anak untuk setiap giliran, dengan agen khusus tanpa alat bawaan, lalu menghapus sesinya. Alat aplikasi tetap berjalan di proses PHP yang menulis jawaban, dan hasilnya diteruskan ke Gemini oleh server alat kecil lewat stdin dan stdout.

**Tech Stack:** Laravel 13, PHP 8.4, `laravel/ai` 1.7, Antigravity CLI 1.6 yang dipasang pengguna, SQLite, Inertia 3, Vue 3.5, Tailwind CSS 4, PHPUnit 12, Vitest 5. Tidak ada paket baru.

**Spesifikasi:** `docs/superpowers/specs/2026-12-25-gemini-langganan-design.md`

## Global Constraints

- PHP 8.4, Laravel 13, SQLite, PHPUnit (bukan Pest). Frontend memakai JavaScript biasa, bukan TypeScript.
- Jangan menambah paket, tabel, atau kolom baru. Dua folder baru, `app/Programs` dan `app/Antigravity`, ada di spesifikasi.
- `php` dan `composer` hanya tersedia di PowerShell, tidak di Git Bash. Semua perintah dijalankan dari `D:\HERD\chatbot`.
- Aplikasi pengguna berjalan dari folder yang sama di `http://localhost:8000`. Jendela servernya tidak dimatikan.
- Folder `tmp` berisi tangkapan layar pengguna. Jangan di-commit.
- Semua teks untuk pengguna berbahasa Indonesia.
- Token login Antigravity tidak pernah dibaca, disimpan, dicatat, atau diteruskan. Login selalu lewat program dan halaman Google. Email akun yang dilaporkan programnya tidak ditampilkan atau dicatat.
- `--dangerously-skip-permissions` tidak pernah dipakai. Hanya alat `mcp_chatbot_*` milik aplikasi yang diizinkan.
- Pengaturan Antigravity milik pengguna di `~/.gemini` tidak diubah. Yang dihapus di sana hanya sesi yang dibuat aplikasi ini.
- `agy usage` tidak pernah dijalankan selagi ada sesi milik aplikasi.
- Kegagalan tidak pernah memindahkan obrolan ke model lain atau ke API key.
- Provider langganan selalu model online, hanya satu, dan hanya bisa dibuat lewat panduan.
- Tes otomatis memakai `tests/Fixtures/agy-tiruan.php` dan `tests/Fixtures/claude-tiruan.php`, tidak pernah akun pengguna.
- Setiap komponen Vue punya satu elemen akar.
- Setelah mengubah PHP, jalankan `vendor\bin\pint --dirty --format agent`.

Blok bertanda **(baru)** adalah isi lengkap berkas. Blok bertanda **(ubah)** adalah `diff` yang bisa diterapkan dengan `git apply`, termasuk pemindahan dan penghapusan berkas.

## Hal yang sudah diuji di prototipe

Seluruh kode di rencana ini sudah dijalankan di salinan sementara. Jumlah tes yang tertulis berasal dari pengulangan tugas demi tugas. Uji di browser memakai database terpisah, `php-cgi` dan nginx seperti `jalankan.bat`, Antigravity 1.6.4 asli, langganan pengguna, dan pesan tiruan. Uji itu memakai sekitar 8% jatah.

| Yang diuji dengan Antigravity asli | Hasil |
|---|---|
| Panduan **Hubungkan Gemini** saat sudah login, lalu **Coba** dengan Helium | Versi diperiksa, lalu modelnya menjawab |
| Pemeriksaan versi dengan agen yang sengaja dirusak | Ditolak, dan pesan pengguna tidak dikirim |
| Ingatan, membaca file, rencana file, dan jurus | Bekerja seperti di model online lain |
| Perintah `Get-Date` | Menunggu **Jalankan**, lalu **Kirim hasil**, lalu jawabannya dilanjutkan di proses baru |
| Dua alat dalam satu langkah, salah satunya dengan hasil 12.000 huruf | Diterima utuh |
| **Stop** di tengah kalimat | Proses dan sesinya hilang dalam sekitar 0,6 detik |
| Berganti ke model lokal dan kembali | Pesan lengkap, dan jawaban dari folder rahasia tidak sampai ke Gemini |
| Setelah semua uji | Tidak ada sesi tersisa, dan email akun tidak ada di halaman, database, maupun log |

Temuan yang membentuk kode, jangan dihapus walaupun terlihat berlebihan:

- **Proses dinyalakan di folder kerja sesinya.** Antigravity membaca `--agent` dari folder prosesnya, bukan dari `cwd` sesinya. Tanpa ini, pemeriksaan versi memeriksa agen yang salah dan tetap lolos.
- **`stop()` dipanggil dari `SendMessage`.** PHP 8.4 tidak menjalankan `finally` di generator bersarang yang ditinggalkan kalau kejadian terakhirnya datang dari tingkat yang lebih dalam. `test_stop_di_tengah_kalimat_menghapus_proses_dan_sesinya` gagal tanpa pemanggilan ini.
- **Folder `brain` dihapus sendiri.** `agy conversations clean` meninggalkan salinan percakapan di sana.
- **Jatah hanya diperiksa saat tidak ada sesi.** `agy usage` menyalin awal pesan setiap sesi ke daftar yang tidak pernah dibersihkannya. Kunci berkasnya juga berlaku antarproses.
- **"not found" dianggap terhapus.** Kalau tidak, catatan sesi yang sudah hilang tidak pernah bisa dibereskan.
- **Kalimat pembuka di setiap pesan.** Pesan yang diawali garis miring dijalankan sebagai perintah Antigravity.
- **Alat dijalankan saat dipanggil, sebelum izin diminta.** Jadi tidak pernah ada izin untuk alat yang belum dijalankan aplikasi.
- **Isian alat disaring menurut skemanya.** Antigravity menambahkan `toolSummary` sendiri.
- **`alwaysLoad` di setiap alat.** Tanpa itu, agen khusus tidak melihat alatnya.
- **`running()` dipanggil sebelum `latestOutput()`.** Urutan sebaliknya bisa kehilangan baris terakhir.

**Batasan yang diketahui:**

- Tombol **Login** belum diuji dengan login sungguhan, karena itu mengubah login Antigravity pengguna. Jalan cadangannya `agy login` di PowerShell.
- Bentuk kesalahan saat jatah habis tidak diketahui, jadi aplikasi menanyakan sisa jatahnya setelah jawaban gagal. Jatahnya tidak sengaja dihabiskan.
- Selama menunggu login, satu dari empat proses PHP terpakai, paling lama 5 menit.
- Pemeriksaan versi berulang setelah Antigravity memperbarui dirinya, jadi jawaban pertama setelah itu lebih lambat sekitar 8 detik.
- Hook global milik pengguna tetap dijalankan Antigravity. Saat ini tidak ada.

## Struktur File

| File | Tanggung jawab |
|---|---|
| `app/Programs/{AccountProgram,AccountPrograms}.php` | Kontrak program resmi, dan pemilihannya menurut jenis provider |
| `app/Programs/{ProgramAnswer,AnswerSteps,Waiting}.php` | Kontrak satu jawaban, dan pencatatan langkah serta alatnya |
| `app/Programs/{ProgramTools,ProgramPrompt,ProgramTurn}.php` | Alat, isi pesan, dan persiapan giliran, dipindahkan dari `app/Claude` |
| `app/Programs/{JsonLines,ProgramFailed,ResetTime}.php` | Membaca keluaran program, kegagalan, dan waktu pulih jatah |
| `app/Antigravity/AntigravityProgram.php` | Mencari program, status dan login, model, jatah, dan menyalakan proses |
| `app/Antigravity/AntigravityProcess.php` | Bicara ACP, menjawab izin, dan menitipkan hasil alat |
| `app/Antigravity/AntigravitySessions.php` | Mencatat, mengunci, dan menghapus sesi buatan aplikasi |
| `app/Antigravity/AntigravityAnswer.php` | Satu jawaban sebagai aliran kejadian |
| `app/Antigravity/AntigravityCheck.php` | Memeriksa versi baru sebelum dipakai |
| `app/Antigravity/AntigravityFailed.php` | Kegagalan beserta pesannya untuk pengguna |
| `app/Antigravity/tool-server.php` | Server alat, dijalankan Antigravity tanpa Laravel |
| `app/Http/Controllers/AccountController.php` | Status, login, dan jatah untuk semua langganan |
| `resources/js/Components/AccountSignIn.vue`, `resources/js/lib/connect.js` | Langkah login dan isi panduan |

---

## Tugas 1: Bagian bersama untuk program resmi

Perilaku Claude langganan tidak berubah di tugas ini, kecuali alamat status dan login-nya. Halaman yang masih terbuka perlu dimuat ulang.

**Files:**
- Create: `app/Http/Controllers/AccountController.php`, `app/Programs/AccountProgram.php`, `app/Programs/AccountPrograms.php`, `app/Programs/AnswerSteps.php`, `app/Programs/JsonLines.php`, `app/Programs/ProgramAnswer.php`, `app/Programs/ProgramFailed.php`, `app/Programs/ResetTime.php`, `app/Programs/Waiting.php`
- Modify: `app/Ai/ErrorTranslator.php`, `app/Ai/ModelCatalog.php`, `app/Ai/ModelProbe.php`, `app/Chat/SendMessage.php`, `app/Claude/ClaudeAnswer.php`, `app/Claude/ClaudeFailed.php`, `app/Claude/ClaudeProcess.php`, `app/Claude/ClaudeProgram.php`, `app/Claude/Waiting.php` (dihapus), `app/Http/Controllers/ClaudeSignInController.php` (dihapus), `app/Claude/ClaudePrompt.php` → `app/Programs/ProgramPrompt.php`, `app/Claude/ClaudeTools.php` → `app/Programs/ProgramTools.php`, `app/Claude/ClaudeTurn.php` → `app/Programs/ProgramTurn.php`, `resources/js/Components/ClaudeSignIn.vue`, `routes/web.php`
- Test: `tests/Feature/ClaudeConnectionTest.php`, `tests/Feature/ClaudeTurnTest.php`

**Interfaces:**
- Consumes: `app/Claude/*`, `SendMessage`, `ModelProbe`, `ModelCatalog`, dan `ErrorTranslator` dari tahap 7.
- Produces:
  - `AccountProgram` dengan `status(): array`, `signIn(): array`, `models(): list<string>`, `usage(): ?array` berisi `remaining` dan `resets_at`, dan `answer(string $instructions, string $model, array $content, ProgramTools $tools = new ProgramTools([]), int $maxSteps = 1, ?int $quietSeconds = null): ProgramAnswer`
  - `AccountPrograms::for(ProviderDriver $driver): ?AccountProgram`
  - `ProgramAnswer` (bisa diulang dengan `foreach`) dengan `isPaused(): bool`, `steps(): array`, `stop(): void`
  - `AnswerSteps::begin(): void`, `write(string $text): void`, `count(): int`, `usedTools(): bool`, `call(ToolCall $call): Generator` yang mengembalikan `?string`, `isPaused(): bool`, `all(): array`
  - `ProgramTools::names(): array`, `definitions(): array`, `isEmpty(): bool`, `call(string $name, array $arguments, string $callId): ?string`, `report(string $name, array $arguments, string $callId): string`
  - `ProgramPrompt::content(array $messages, bool $isResuming = false): array`, dengan gambar berbentuk `['type' => 'image', 'mime' => …, 'data' => base64]`
  - `ProgramTurn::start(AccountProgram $program, PendingTurn $turn, ChatAgent $agent): self`
  - `ProgramFailed` dengan `$error` bertipe `TranslatedError`, `JsonLines::read(InvokedProcess $process, int $quietSeconds, Closure $silence): Generator`, dan `ResetTime::describe(?int $resetsAt): string`
  - `GET /settings/accounts/{driver}`, `POST /settings/accounts/{driver}/sign-in`, dan `GET /settings/accounts/{driver}/usage`

- [ ] **Langkah 1: Tulis tes yang gagal**

**`tests/Feature/ClaudeConnectionTest.php`** (ubah)

```diff
diff --git a/tests/Feature/ClaudeConnectionTest.php b/tests/Feature/ClaudeConnectionTest.php
index 5232a78..9e333dc 100644
--- a/tests/Feature/ClaudeConnectionTest.php
+++ b/tests/Feature/ClaudeConnectionTest.php
@@ -26,7 +26,7 @@ public function test_status_login_dilaporkan_tanpa_data_akun(array $status, arra
     {
         $this->fakeClaude(['status' => $status]);
 
-        $this->getJson('/settings/claude')->assertOk()->assertExactJson(['installed' => true, ...$expected]);
+        $this->getJson('/settings/accounts/claude-subscription')->assertOk()->assertExactJson(['installed' => true, ...$expected]);
     }
 
     /**
@@ -45,15 +45,15 @@ public function test_program_yang_belum_terpasang_dilaporkan(): void
     {
         config(['chat.claude.command' => []]);
 
-        $this->getJson('/settings/claude')->assertOk()->assertExactJson(['installed' => false, 'signed_in' => false, 'other_account' => false, 'plan' => null]);
-        $this->postJson('/settings/claude/sign-in')->assertUnprocessable()->assertJsonPath('message', 'Claude Code tidak ditemukan di PC ini. Hubungkan lagi lewat Pengaturan.');
+        $this->getJson('/settings/accounts/claude-subscription')->assertOk()->assertExactJson(['installed' => false, 'signed_in' => false, 'other_account' => false, 'plan' => null]);
+        $this->postJson('/settings/accounts/claude-subscription/sign-in')->assertUnprocessable()->assertJsonPath('message', 'Claude Code tidak ditemukan di PC ini. Hubungkan lagi lewat Pengaturan.');
     }
 
     public function test_login_dijalankan_oleh_claude_code(): void
     {
         $this->fakeClaude(['status' => self::SIGNED_OUT, 'statusSesudahLogin' => ['loggedIn' => true, 'authMethod' => 'claude.ai', 'subscriptionType' => 'pro']]);
 
-        $this->postJson('/settings/claude/sign-in')->assertOk()->assertJson(['signed_in' => true, 'plan' => 'pro']);
+        $this->postJson('/settings/accounts/claude-subscription/sign-in')->assertOk()->assertJson(['signed_in' => true, 'plan' => 'pro']);
 
         $this->assertContains('auth login --claudeai', $this->claudeReceived('perintah'));
     }
@@ -62,10 +62,16 @@ public function test_login_yang_tidak_diselesaikan_dijelaskan(): void
     {
         $this->fakeClaude(['status' => self::SIGNED_OUT, 'statusSesudahLogin' => self::SIGNED_OUT]);
 
-        $this->postJson('/settings/claude/sign-in')->assertUnprocessable()
+        $this->postJson('/settings/accounts/claude-subscription/sign-in')->assertUnprocessable()
             ->assertJsonPath('message', 'Login belum selesai. Coba lagi, atau jalankan “claude auth login” di PowerShell lalu klik Periksa lagi.');
     }
 
+    public function test_penyedia_tanpa_akun_tidak_punya_alamat_login(): void
+    {
+        $this->getJson('/settings/accounts/openai')->assertNotFound();
+        $this->getJson('/settings/accounts/tidak-ada')->assertNotFound();
+    }
+
     public function test_langganan_disimpan_sebagai_penyedia_online_tanpa_key(): void
     {
         $lokal = ProviderModel::factory()->create(['is_default' => true]);
```

**`tests/Feature/ClaudeTurnTest.php`** (ubah)

```diff
diff --git a/tests/Feature/ClaudeTurnTest.php b/tests/Feature/ClaudeTurnTest.php
index 099bc4f..e98afe7 100644
--- a/tests/Feature/ClaudeTurnTest.php
+++ b/tests/Feature/ClaudeTurnTest.php
@@ -229,6 +229,22 @@ public function test_stop_berlaku_walaupun_claude_sedang_diam(): void
         $this->assertClaudeCleanedUp();
     }
 
+    public function test_stop_di_tengah_kalimat_menghapus_proses_dan_file_petunjuknya(): void
+    {
+        $this->fakeClaude(['giliran' => [[[['diam' => 1.5], 'Satu', ['diam' => 1.5], ' dua', ['diam' => 30]]]]]);
+
+        foreach (app(SendMessage::class)->handle($this->pendingTurn('Hitung', $this->claudeModel())) as $event) {
+            $turnId ??= $event['turn_id'];
+
+            if ($event['type'] === 'text') {
+                $this->post("/turns/{$turnId}/stop")->assertNoContent();
+            }
+        }
+
+        $this->assertSame('stopped', $event['type']);
+        $this->assertClaudeCleanedUp();
+    }
+
     public function test_diam_melewati_batas_waktu_dianggap_gagal(): void
     {
         config(['chat.request_timeout' => 1]);
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
php artisan test --compact tests/Feature/ClaudeConnectionTest.php tests/Feature/ClaudeTurnTest.php
```

Hasil: 6 dari 36 tes gagal, karena alamat barunya belum ada. Tes **Stop** yang baru sudah lulus. Tes itu menjaga perilaku Claude selama kodenya dipindahkan.

- [ ] **Langkah 3: Pindahkan bagian yang dipakai bersama**

**`app/Programs/AccountProgram.php`** (baru)

```php
<?php

namespace App\Programs;

/**
 * Program resmi yang terpasang di PC ini, untuk memakai langganan pengguna. Login dan tokennya hanya diurus program itu sendiri.
 */
interface AccountProgram
{
    /**
     * @return array{installed: bool, signed_in: bool, other_account: bool, plan: ?string}
     */
    public function status(): array;

    /**
     * Program membuka halaman login di browser, dan baru kembali setelah pengguna selesai.
     *
     * @return array{installed: bool, signed_in: bool, other_account: bool, plan: ?string}
     */
    public function signIn(): array;

    /**
     * Model untuk akun ini. Tidak memakai jatah.
     *
     * @return list<string>
     */
    public function models(): array;

    /**
     * @return array{remaining: float, resets_at: int}|null bagian jatah yang tersisa dan waktu pulihnya dalam detik Unix, atau kosong kalau tidak diketahui
     */
    public function usage(): ?array;

    /**
     * @param  list<array<string, string>>  $content  isi pesan dari ProgramPrompt
     * @param  int  $maxSteps  langkah terakhir hanya untuk menjawab, seperti di SDK
     */
    public function answer(string $instructions, string $model, array $content, ProgramTools $tools = new ProgramTools([]), int $maxSteps = 1, ?int $quietSeconds = null): ProgramAnswer;
}
```

**`app/Programs/AccountPrograms.php`** (baru)

```php
<?php

namespace App\Programs;

use App\Ai\ProviderDriver;
use App\Claude\ClaudeProgram;

class AccountPrograms
{
    public function __construct(private readonly ClaudeProgram $claude) {}

    /** Kosong kalau penyedianya dihubungi lewat alamat dan API key. */
    public function for(ProviderDriver $driver): ?AccountProgram
    {
        return match ($driver) {
            ProviderDriver::ClaudeSubscription => $this->claude,
            default => null,
        };
    }
}
```

**`app/Programs/ProgramFailed.php`** (baru)

```php
<?php

namespace App\Programs;

use App\Ai\TranslatedError;
use RuntimeException;

/**
 * Program resmi tidak bisa menyelesaikan permintaan. Pesan untuk pengguna sudah disiapkan, dan rincian teknisnya untuk log.
 */
abstract class ProgramFailed extends RuntimeException
{
    final protected function __construct(public readonly TranslatedError $error, string $detail)
    {
        parent::__construct($detail);
    }
}
```

**`app/Programs/ProgramAnswer.php`** (baru)

```php
<?php

namespace App\Programs;

use IteratorAggregate;
use Laravel\Ai\Streaming\Events\StreamEvent;

/**
 * Satu jawaban dari program resmi. Kejadiannya sama dengan aliran dari SDK.
 *
 * @extends IteratorAggregate<int, StreamEvent|Waiting>
 */
interface ProgramAnswer extends IteratorAggregate
{
    /** Benar kalau ada usulan yang menunggu keputusan pengguna. */
    public function isPaused(): bool;

    /**
     * Langkah jawaban ini, dalam bentuk yang disimpan SDK.
     *
     * @return list<array<string, mixed>>
     */
    public function steps(): array;

    /**
     * Akhiri prosesnya dan hapus sisanya. Wajib dipanggil kalau jawabannya tidak dibaca sampai selesai: PHP tidak selalu
     * menjalankan finally di generator bersarang yang ditinggalkan. Aman dipanggil lebih dari sekali.
     */
    public function stop(): void;
}
```

**`app/Programs/AnswerSteps.php`** (baru)

```php
<?php

namespace App\Programs;

use App\Ai\PrepareMessagesForModel;
use Generator;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\Streaming\Events;
use Laravel\Ai\Streaming\Events\StreamEvent;

/**
 * Langkah satu jawaban, dan alat yang berjalan di dalamnya. Alatnya berjalan di proses ini, karena batas dan catatan satu giliran ada di sini.
 */
class AnswerSteps
{
    /** @var list<array<string, mixed>> */
    private array $steps = [];

    private bool $isPaused = false;

    public function __construct(private readonly ProgramTools $tools, private readonly int $maxSteps) {}

    public function begin(): void
    {
        $this->steps[] = ['content' => '', 'tool_calls' => [], 'reasoning' => '', 'replay_blocks' => [], 'provider_tool_calls' => []];
    }

    public function write(string $text): void
    {
        $this->steps[array_key_last($this->steps)]['content'] .= $text;
    }

    public function count(): int
    {
        return count($this->steps);
    }

    /** Benar kalau langkah terakhir sudah memakai alat. */
    public function usedTools(): bool
    {
        return $this->steps !== [] && $this->steps[array_key_last($this->steps)]['tool_calls'] !== [];
    }

    /**
     * Jalankan satu alat dan kembalikan hasilnya, atau kosong kalau usulannya menunggu pengguna.
     *
     * @return Generator<int, StreamEvent, mixed, ?string>
     */
    public function call(ToolCall $call): Generator
    {
        yield new Events\ToolCall($call->id, $call, time());

        $result = $this->count() >= $this->maxSteps ? PrepareMessagesForModel::TOOLS_USED_UP : $this->tools->call($call->name, $call->arguments, $call->id);

        $this->steps[array_key_last($this->steps)]['tool_calls'][] = [
            'id' => $call->id, 'name' => $call->name, 'arguments' => $call->arguments, 'result_id' => null,
            ...$result === null ? ['approval_reason' => null] : ['result' => $result],
        ];

        if ($result === null) {
            $this->isPaused = true;
        } else {
            yield new Events\ToolResult($call->id, new ToolResult($call->id, $call->name, $call->arguments, $result), true, null, time());
        }

        return $result;
    }

    public function isPaused(): bool
    {
        return $this->isPaused;
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function all(): array
    {
        return array_values(array_filter($this->steps, fn (array $step): bool => $step['content'] !== '' || $step['tool_calls'] !== []));
    }
}
```

**`app/Programs/JsonLines.php`** (baru)

```php
<?php

namespace App\Programs;

use Closure;
use Generator;
use Illuminate\Contracts\Process\InvokedProcess;

/**
 * Membaca pesan dari program yang menulis satu JSON per baris.
 */
class JsonLines
{
    private const LOOK_EVERY_MICROSECONDS = 20_000;

    private const WAITING_EVERY_SECONDS = 1.0;

    /**
     * Pesan sampai prosesnya berakhir. Setiap detik tanpa kabar menghasilkan null, supaya pembacanya sempat berhenti.
     *
     * @param  int  $quietSeconds  batas tanpa kabar sebelum dianggap gagal
     * @param  Closure(): ProgramFailed  $silence
     * @return Generator<int, array<string, mixed>|null>
     */
    public static function read(InvokedProcess $process, int $quietSeconds, Closure $silence): Generator
    {
        $buffer = '';
        $heardAt = $toldAt = microtime(true);

        while (true) {
            // Ditanyakan sebelum membaca, supaya baris terakhirnya tidak terlewat.
            $isRunning = $process->running();
            $output = $process->latestOutput();
            $buffer .= $output;

            while (($end = strpos($buffer, "\n")) !== false) {
                $message = json_decode(substr($buffer, 0, $end), true);
                $buffer = substr($buffer, $end + 1);

                if (is_array($message)) {
                    yield $message;
                }

                // Alat yang lama berjalan di antara dua pesan bukan berarti programnya diam.
                $heardAt = $toldAt = microtime(true);
            }

            if (! $isRunning) {
                return;
            }

            if ($output !== '') {
                continue;
            }

            if (microtime(true) - $heardAt > $quietSeconds) {
                throw $silence();
            }

            if (microtime(true) - $toldAt >= self::WAITING_EVERY_SECONDS) {
                $toldAt = microtime(true);

                yield null;
            }

            usleep(self::LOOK_EVERY_MICROSECONDS);
        }
    }
}
```

**`app/Programs/ResetTime.php`** (baru)

```php
<?php

namespace App\Programs;

use Illuminate\Support\Carbon;

/**
 * Kalimat tentang kapan jatah langganan pulih.
 */
class ResetTime
{
    /**
     * @param  ?int  $resetsAt  dalam detik Unix
     */
    public static function describe(?int $resetsAt): string
    {
        if ($resetsAt === null) {
            return '';
        }

        $time = Carbon::createFromTimestamp($resetsAt, config('app.timezone'))->locale('id');

        return ' Pulih '.($time->isToday() ? 'hari ini' : $time->isoFormat('dddd, D MMMM')).' pukul '.$time->format('H.i').'.';
    }
}
```

**`app/Programs/Waiting.php`** (baru)

```php
<?php

namespace App\Programs;

/**
 * Tanda bahwa program resminya masih bekerja tanpa mengirim apa pun.
 */
final readonly class Waiting {}
```

**`app/Claude/Waiting.php`** (ubah)

```diff
diff --git a/app/Claude/Waiting.php b/app/Claude/Waiting.php
deleted file mode 100644
index 49bf2f9..0000000
--- a/app/Claude/Waiting.php
+++ /dev/null
@@ -1,8 +0,0 @@
-<?php
-
-namespace App\Claude;
-
-/**
- * Tanda bahwa Claude Code masih bekerja tanpa mengirim apa pun.
- */
-final readonly class Waiting {}
```

**`app/Programs/ProgramTools.php`** (ubah)

```diff
diff --git a/app/Claude/ClaudeTools.php b/app/Programs/ProgramTools.php
similarity index 63%
rename from app/Claude/ClaudeTools.php
rename to app/Programs/ProgramTools.php
index 45e29a6..4791b36 100644
--- a/app/Claude/ClaudeTools.php
+++ b/app/Programs/ProgramTools.php
@@ -1,6 +1,6 @@
 <?php
 
-namespace App\Claude;
+namespace App\Programs;
 
 use Illuminate\JsonSchema\JsonSchemaTypeFactory;
 use Laravel\Ai\Contracts\Approvable;
@@ -9,9 +9,9 @@
 use Laravel\Ai\Tools\Request;
 
 /**
- * Alat aplikasi ini, dalam bentuk server MCP yang dikenal Claude Code.
+ * Alat aplikasi ini, dalam bentuk yang dikenal server MCP.
  */
-class ClaudeTools
+class ProgramTools
 {
     /**
      * @param  list<Tool>  $tools
@@ -24,36 +24,19 @@ public function isEmpty(): bool
     }
 
     /**
-     * Benar kalau Claude Code hanya punya alat dari aplikasi ini, dan semuanya tersambung.
-     *
-     * @param  list<string>  $reported
+     * @return list<string>
      */
-    public function match(array $reported): bool
+    public function names(): array
     {
-        $offered = array_map(fn (Tool $tool): string => ClaudeProgram::TOOL_PREFIX.$tool->name(), $this->tools);
-        sort($offered);
-        sort($reported);
-
-        return $offered === $reported;
+        return array_map(fn (Tool $tool): string => $tool->name(), $this->tools);
     }
 
     /**
-     * Balasan untuk permintaan selain pemanggilan alat.
-     *
-     * @param  array<string, mixed>  $message
-     * @return array<string, mixed>|object
+     * @return list<array<string, mixed>>
      */
-    public function answer(array $message): array|object
+    public function definitions(): array
     {
-        return match ($message['method'] ?? null) {
-            'initialize' => [
-                'protocolVersion' => $message['params']['protocolVersion'] ?? '2025-06-18',
-                'capabilities' => ['tools' => (object) []],
-                'serverInfo' => ['name' => ClaudeProgram::TOOL_SERVER, 'version' => '1.0.0'],
-            ],
-            'tools/list' => ['tools' => array_map($this->definition(...), $this->tools)],
-            default => (object) [],
-        };
+        return array_map($this->definition(...), $this->tools);
     }
 
     /**
```

**`app/Programs/ProgramPrompt.php`** (ubah)

```diff
diff --git a/app/Claude/ClaudePrompt.php b/app/Programs/ProgramPrompt.php
similarity index 88%
rename from app/Claude/ClaudePrompt.php
rename to app/Programs/ProgramPrompt.php
index 3e7daca..3c04fa2 100644
--- a/app/Claude/ClaudePrompt.php
+++ b/app/Programs/ProgramPrompt.php
@@ -1,6 +1,6 @@
 <?php
 
-namespace App\Claude;
+namespace App\Programs;
 
 use Laravel\Ai\Files\StoredImage;
 use Laravel\Ai\Messages\AssistantMessage;
@@ -11,9 +11,9 @@
 use Laravel\Ai\Responses\Data\ToolResult;
 
 /**
- * Menulis riwayat menjadi satu pesan, karena Claude Code hanya menerima pesan pengguna.
+ * Menulis riwayat menjadi satu pesan, karena program resmi hanya menerima pesan pengguna.
  */
-class ClaudePrompt
+class ProgramPrompt
 {
     private const HISTORY = '(Catatan aplikasi: Di bawah ini percakapan sejauh ini. [Pengguna] adalah pesan pengguna, [Kamu] adalah jawabanmu, dan [Hasil alat] adalah balasan alat. '
         .'Alat yang hanya membaca atau mencari tidak dicantumkan di jawaban lama, jadi jangan menyimpulkan bahwa kamu tidak memakainya. '
@@ -24,7 +24,7 @@ class ClaudePrompt
     /**
      * @param  list<Message>  $messages  riwayat yang sudah disiapkan, diakhiri pesan yang harus dijawab
      * @param  bool  $isResuming  benar kalau jawaban terakhir dijeda dan sekarang dilanjutkan
-     * @return list<array<string, mixed>>
+     * @return list<array<string, string>> potongan teks, dan gambar dalam base64
      */
     public static function content(array $messages, bool $isResuming = false): array
     {
@@ -40,7 +40,7 @@ public static function content(array $messages, bool $isResuming = false): array
     }
 
     /**
-     * @return list<array<string, mixed>>
+     * @return list<array<string, string>>
      */
     private static function blocks(Message $message): array
     {
@@ -59,13 +59,12 @@ private static function blocks(Message $message): array
     }
 
     /**
-     * @return list<array<string, mixed>>
+     * @return list<array<string, string>>
      */
     private static function images(UserMessage $message): array
     {
         return $message->attachments->whereInstanceOf(StoredImage::class)->map(fn (StoredImage $image): array => [
-            'type' => 'image',
-            'source' => ['type' => 'base64', 'media_type' => $image->mimeType(), 'data' => base64_encode($image->content())],
+            'type' => 'image', 'mime' => $image->mimeType(), 'data' => base64_encode($image->content()),
         ])->values()->all();
     }
 
```

**`app/Programs/ProgramTurn.php`** (ubah)

```diff
diff --git a/app/Claude/ClaudeTurn.php b/app/Programs/ProgramTurn.php
similarity index 70%
rename from app/Claude/ClaudeTurn.php
rename to app/Programs/ProgramTurn.php
index 22b5612..af578ba 100644
--- a/app/Claude/ClaudeTurn.php
+++ b/app/Programs/ProgramTurn.php
@@ -1,6 +1,6 @@
 <?php
 
-namespace App\Claude;
+namespace App\Programs;
 
 use App\Ai\ChatAgent;
 use App\Chat\PendingTurn;
@@ -10,18 +10,18 @@
 use Laravel\Ai\Responses\Data\ToolResult;
 
 /**
- * Satu giliran obrolan yang dijawab Claude Code, termasuk melanjutkan jawaban yang dijeda.
+ * Satu giliran obrolan yang dijawab program resmi, termasuk melanjutkan jawaban yang dijeda.
  */
-class ClaudeTurn
+class ProgramTurn
 {
     /**
      * @param  list<array<string, mixed>>  $earlierSteps  langkah sebelum jawabannya dijeda, sudah berisi laporan usulannya
      */
-    private function __construct(public readonly ClaudeAnswer $answer, private readonly array $earlierSteps) {}
+    private function __construct(public readonly ProgramAnswer $answer, private readonly array $earlierSteps) {}
 
-    public static function start(ClaudeProgram $program, PendingTurn $turn, ChatAgent $agent): self
+    public static function start(AccountProgram $program, PendingTurn $turn, ChatAgent $agent): self
     {
-        $tools = new ClaudeTools($agent->tools());
+        $tools = new ProgramTools($agent->tools());
         $steps = $turn->resumes->steps ?? [];
         $reports = [];
 
@@ -37,11 +37,10 @@ public static function start(ClaudeProgram $program, PendingTurn $turn, ChatAgen
 
         $messages = $agent->preparedMessages($turn->resumes === null ? new UserMessage($turn->text, $turn->attachments()) : null);
 
-        return new self(new ClaudeAnswer(
-            $program,
+        return new self($program->answer(
             $agent->instructions(),
             $turn->model->model,
-            ClaudePrompt::content([...$messages, ...$reports === [] ? [] : [new ToolResultMessage(collect($reports))]], $turn->resumes !== null),
+            ProgramPrompt::content([...$messages, ...$reports === [] ? [] : [new ToolResultMessage(collect($reports))]], $turn->resumes !== null),
             $tools,
             ChatAgent::MAX_STEPS,
         ), $steps);
```

- [ ] **Langkah 4: Claude memakai bagian bersama**

**`app/Claude/ClaudeFailed.php`** (ubah)

```diff
diff --git a/app/Claude/ClaudeFailed.php b/app/Claude/ClaudeFailed.php
index ccea9a5..0fdd130 100644
--- a/app/Claude/ClaudeFailed.php
+++ b/app/Claude/ClaudeFailed.php
@@ -3,19 +3,14 @@
 namespace App\Claude;
 
 use App\Ai\TranslatedError;
-use Illuminate\Support\Carbon;
-use RuntimeException;
+use App\Programs\ProgramFailed;
+use App\Programs\ResetTime;
 
 /**
- * Claude Code tidak bisa menyelesaikan permintaan. Pesan untuk pengguna sudah disiapkan, dan rincian teknisnya untuk log.
+ * Claude Code tidak bisa menyelesaikan permintaan.
  */
-class ClaudeFailed extends RuntimeException
+class ClaudeFailed extends ProgramFailed
 {
-    private function __construct(public readonly TranslatedError $error, string $detail)
-    {
-        parent::__construct($detail);
-    }
-
     public static function notInstalled(): self
     {
         return new self(new TranslatedError('Claude Code tidak ditemukan di PC ini. Hubungkan lagi lewat Pengaturan.', needsSettings: true), 'Program claude tidak ditemukan.');
@@ -52,7 +47,7 @@ public static function reported(?string $category, string $detail, string $model
     {
         return match (true) {
             in_array($category, ['authentication_failed', 'oauth_org_not_allowed'], true) => self::notSignedIn($detail),
-            $category === 'rate_limit' => new self(new TranslatedError('Jatah langganan Claude Anda habis.'.self::resetTime($resetsAt).' Tunggu atau ganti model.'), $detail),
+            $category === 'rate_limit' => new self(new TranslatedError('Jatah langganan Claude Anda habis.'.ResetTime::describe($resetsAt).' Tunggu atau ganti model.'), $detail),
             $category === 'billing_error' => new self(new TranslatedError('Langganan Claude Anda tidak bisa dipakai untuk model ini. Periksa langganannya di claude.ai atau ganti model.'), $detail),
             $category === 'model_not_found' => new self(new TranslatedError("Model {$model} tidak tersedia di langganan Anda. Ambil ulang daftar model di Pengaturan.", needsSettings: true), $detail),
             in_array($category, ['overloaded', 'server_error'], true) => new self(new TranslatedError('Server Claude sedang sibuk. Coba lagi sebentar lagi.'), $detail),
@@ -60,15 +55,4 @@ public static function reported(?string $category, string $detail, string $model
             default => self::stopped($detail),
         };
     }
-
-    private static function resetTime(?int $resetsAt): string
-    {
-        if ($resetsAt === null) {
-            return '';
-        }
-
-        $time = Carbon::createFromTimestamp($resetsAt, config('app.timezone'))->locale('id');
-
-        return ' Pulih '.($time->isToday() ? 'hari ini' : $time->isoFormat('dddd, D MMMM')).' pukul '.$time->format('H.i').'.';
-    }
 }
```

**`app/Claude/ClaudeProcess.php`** (ubah)

```diff
diff --git a/app/Claude/ClaudeProcess.php b/app/Claude/ClaudeProcess.php
index 79a8fc0..0c8c579 100644
--- a/app/Claude/ClaudeProcess.php
+++ b/app/Claude/ClaudeProcess.php
@@ -2,6 +2,7 @@
 
 namespace App\Claude;
 
+use App\Programs\JsonLines;
 use Generator;
 use Illuminate\Contracts\Process\InvokedProcess;
 use Illuminate\Support\Facades\File;
@@ -15,10 +16,6 @@ class ClaudeProcess
 {
     private const INITIALIZE = 'initialize';
 
-    private const LOOK_EVERY_MICROSECONDS = 20_000;
-
-    private const WAITING_EVERY_SECONDS = 1.0;
-
     public function __construct(
         private readonly InvokedProcess $process,
         private readonly InputStream $input,
@@ -53,13 +50,15 @@ public static function opening(?array $message): ?array
     }
 
     /**
-     * @param  list<array<string, mixed>>  $content
+     * @param  list<array<string, string>>  $content  isi pesan dari ProgramPrompt
      */
     public function ask(array $content): void
     {
         File::delete($this->instructionsFile);
 
-        $this->send(['type' => 'user', 'message' => ['role' => 'user', 'content' => $content]]);
+        $this->send(['type' => 'user', 'message' => ['role' => 'user', 'content' => array_map(fn (array $part): array => $part['type'] === 'image'
+            ? ['type' => 'image', 'source' => ['type' => 'base64', 'media_type' => $part['mime'], 'data' => $part['data']]]
+            : $part, $content)]]);
     }
 
     /**
@@ -87,46 +86,10 @@ public function reply(array $request, array|object $result): void
      */
     public function messages(int $quietSeconds): Generator
     {
-        $buffer = '';
-        $heardAt = $toldAt = microtime(true);
-
-        while (true) {
-            // Ditanyakan sebelum membaca, supaya baris terakhirnya tidak terlewat.
-            $isRunning = $this->process->running();
-            $output = $this->process->latestOutput();
-            $buffer .= $output;
-
-            while (($end = strpos($buffer, "\n")) !== false) {
-                $message = json_decode(substr($buffer, 0, $end), true);
-                $buffer = substr($buffer, $end + 1);
-
-                if (is_string($message['type'] ?? null)) {
-                    yield $message;
-                }
-
-                // Alat yang lama berjalan di antara dua pesan bukan berarti Claude Code diam.
-                $heardAt = $toldAt = microtime(true);
-            }
-
-            if (! $isRunning) {
-                return;
+        foreach (JsonLines::read($this->process, $quietSeconds, fn (): ClaudeFailed => ClaudeFailed::stopped('Tidak ada kabar dari Claude Code sampai batas waktu.')) as $message) {
+            if ($message === null || is_string($message['type'] ?? null)) {
+                yield $message;
             }
-
-            if ($output !== '') {
-                continue;
-            }
-
-            if (microtime(true) - $heardAt > $quietSeconds) {
-                throw ClaudeFailed::stopped('Tidak ada kabar dari Claude Code sampai batas waktu.');
-            }
-
-            if (microtime(true) - $toldAt >= self::WAITING_EVERY_SECONDS) {
-                $toldAt = microtime(true);
-
-                yield null;
-            }
-
-            usleep(self::LOOK_EVERY_MICROSECONDS);
         }
     }
 
```

**`app/Claude/ClaudeProgram.php`** (ubah)

```diff
diff --git a/app/Claude/ClaudeProgram.php b/app/Claude/ClaudeProgram.php
index 82bdc15..82d5b0d 100644
--- a/app/Claude/ClaudeProgram.php
+++ b/app/Claude/ClaudeProgram.php
@@ -3,6 +3,8 @@
 namespace App\Claude;
 
 use App\Pc\ChildEnvironment;
+use App\Programs\AccountProgram;
+use App\Programs\ProgramTools;
 use Illuminate\Contracts\Process\ProcessResult;
 use Illuminate\Process\Exceptions\ProcessTimedOutException;
 use Illuminate\Process\PendingProcess;
@@ -14,9 +16,9 @@
 use Throwable;
 
 /**
- * Claude Code yang terpasang di PC ini. Login dan tokennya hanya diurus program itu sendiri.
+ * Claude Code, program resmi Anthropic untuk langganan Claude.
  */
-class ClaudeProgram
+class ClaudeProgram implements AccountProgram
 {
     /** Server alat milik aplikasi ini, dan awalan yang diberikan Claude Code untuk nama alatnya. */
     public const TOOL_SERVER = 'chatbot';
@@ -27,9 +29,6 @@ class ClaudeProgram
 
     private const OLD_FILE_SECONDS = 3600;
 
-    /**
-     * @return array{installed: bool, signed_in: bool, other_account: bool, plan: ?string}
-     */
     public function status(): array
     {
         if ($this->command() === null) {
@@ -48,11 +47,6 @@ public function status(): array
         ];
     }
 
-    /**
-     * Claude Code membuka halaman Anthropic di browser, dan baru kembali setelah pengguna selesai login.
-     *
-     * @return array{installed: bool, signed_in: bool, other_account: bool, plan: ?string}
-     */
     public function signIn(): array
     {
         try {
@@ -67,11 +61,6 @@ public function signIn(): array
         return $status['signed_in'] ? $status : throw ClaudeFailed::signInUnfinished("Program login berakhir dengan kode {$exitCode}.");
     }
 
-    /**
-     * Model untuk akun ini, menurut Claude Code. Tidak memakai jatah.
-     *
-     * @return list<string>
-     */
     public function models(): array
     {
         $process = $this->open('Jawab sesingkat mungkin.', needsNewestModels: true);
@@ -93,6 +82,17 @@ public function models(): array
         throw ClaudeFailed::stopped('Daftar model tidak diterima.');
     }
 
+    /** Claude Code tidak menyediakan cara resmi untuk membacanya dari program lain. */
+    public function usage(): ?array
+    {
+        return null;
+    }
+
+    public function answer(string $instructions, string $model, array $content, ProgramTools $tools = new ProgramTools([]), int $maxSteps = 1, ?int $quietSeconds = null): ClaudeAnswer
+    {
+        return new ClaudeAnswer($this, $instructions, $model, $content, $tools, $maxSteps, $quietSeconds);
+    }
+
     /**
      * Nyalakan Claude Code tanpa alat bawaan, tanpa pengaturan pribadi pengguna, dan tanpa menyimpan percakapannya.
      *
```

**`app/Claude/ClaudeAnswer.php`** (ubah)

```diff
diff --git a/app/Claude/ClaudeAnswer.php b/app/Claude/ClaudeAnswer.php
index 34dd6b8..54959ea 100644
--- a/app/Claude/ClaudeAnswer.php
+++ b/app/Claude/ClaudeAnswer.php
@@ -2,55 +2,53 @@
 
 namespace App\Claude;
 
-use App\Ai\PrepareMessagesForModel;
+use App\Programs\AnswerSteps;
+use App\Programs\ProgramAnswer;
+use App\Programs\ProgramTools;
+use App\Programs\Waiting;
 use Generator;
 use Illuminate\Support\Str;
-use IteratorAggregate;
 use Laravel\Ai\Responses\Data\ToolCall;
-use Laravel\Ai\Responses\Data\ToolResult;
 use Laravel\Ai\Streaming\Events;
 use Laravel\Ai\Streaming\Events\StreamEvent;
 
 /**
- * Satu jawaban dari Claude Code. Kejadiannya sama dengan aliran dari SDK, dan prosesnya selalu diakhiri
- * saat jawabannya selesai, dijeda, gagal, atau tidak dibaca lagi.
- *
- * @implements IteratorAggregate<int, StreamEvent|Waiting>
+ * Satu jawaban dari Claude Code.
  */
-class ClaudeAnswer implements IteratorAggregate
+class ClaudeAnswer implements ProgramAnswer
 {
     /** Kesempatan untuk menjawab setelah alatnya habis. Setelah itu Claude Code berhenti sendiri. */
     private const SPARE_STEPS = 2;
 
-    /** @var list<array<string, mixed>> */
-    private array $steps = [];
+    private readonly AnswerSteps $steps;
 
-    private bool $isPaused = false;
+    private ?ClaudeProcess $process = null;
 
     private ?string $errorCategory = null;
 
     private ?int $resetsAt = null;
 
     /**
-     * @param  list<array<string, mixed>>  $content  isi pesan dari ClaudePrompt
-     * @param  int  $maxSteps  langkah terakhir hanya untuk menjawab, seperti di SDK
+     * @param  list<array<string, string>>  $content
      */
     public function __construct(
         private readonly ClaudeProgram $program,
         private readonly string $instructions,
         private readonly string $model,
         private readonly array $content,
-        private readonly ClaudeTools $tools = new ClaudeTools([]),
-        private readonly int $maxSteps = 1,
-        private readonly ?int $quietSeconds = null,
-    ) {}
+        private readonly ProgramTools $tools,
+        private readonly int $maxSteps,
+        private readonly ?int $quietSeconds,
+    ) {
+        $this->steps = new AnswerSteps($tools, $maxSteps);
+    }
 
     /**
      * @return Generator<int, StreamEvent|Waiting>
      */
     public function getIterator(): Generator
     {
-        $process = $this->program->open($this->instructions, $this->model, ! $this->tools->isEmpty(), $this->maxSteps + self::SPARE_STEPS);
+        $process = $this->process = $this->program->open($this->instructions, $this->model, ! $this->tools->isEmpty(), $this->maxSteps + self::SPARE_STEPS);
 
         try {
             $process->initialize();
@@ -70,31 +68,31 @@ public function getIterator(): Generator
                     yield from $this->read($message);
                 }
 
-                if ($this->isPaused) {
+                if ($this->isPaused()) {
                     return;
                 }
             }
 
             throw ClaudeFailed::stopped('Proses berakhir tanpa hasil. '.$process->errorOutput());
         } finally {
-            $process->stop();
+            $this->stop();
         }
     }
 
-    /** Benar kalau ada usulan yang menunggu keputusan pengguna. */
     public function isPaused(): bool
     {
-        return $this->isPaused;
+        return $this->steps->isPaused();
     }
 
-    /**
-     * Langkah jawaban ini, dalam bentuk yang disimpan SDK.
-     *
-     * @return list<array<string, mixed>>
-     */
     public function steps(): array
     {
-        return array_values(array_filter($this->steps, fn (array $step): bool => $step['content'] !== '' || $step['tool_calls'] !== []));
+        return $this->steps->all();
+    }
+
+    public function stop(): void
+    {
+        $this->process?->stop();
+        $this->process = null;
     }
 
     /**
@@ -104,7 +102,7 @@ public function steps(): array
     private function read(array $message): Generator
     {
         // Dikirim sebelum model diminta menjawab, jadi alat yang tidak dikenal belum sempat berjalan.
-        if ($message['type'] === 'system' && ($message['subtype'] ?? null) === 'init' && ! $this->tools->match($message['tools'] ?? [])) {
+        if ($message['type'] === 'system' && ($message['subtype'] ?? null) === 'init' && ! $this->hasOnlyOurTools($message['tools'] ?? [])) {
             throw ClaudeFailed::unexpectedTools($message['tools'] ?? []);
         }
 
@@ -128,11 +126,11 @@ private function stream(array $event): Generator
         $delta = $event['delta'] ?? [];
 
         if ($event['type'] === 'message_start') {
-            $this->steps[] = ['content' => '', 'tool_calls' => [], 'reasoning' => '', 'replay_blocks' => [], 'provider_tool_calls' => []];
+            $this->steps->begin();
         } elseif (($block['type'] ?? null) === 'tool_use') {
             yield new Events\ToolInputStart($id, $block['id'], $this->shortName($block['name']), time());
         } elseif (($delta['type'] ?? null) === 'text_delta') {
-            $this->steps[array_key_last($this->steps)]['content'] .= $delta['text'];
+            $this->steps->write($delta['text']);
 
             yield new Events\TextDelta($id, $id, $delta['text'], time());
         } elseif (($delta['type'] ?? null) === 'input_json_delta') {
@@ -143,7 +141,7 @@ private function stream(array $event): Generator
     }
 
     /**
-     * Layani server alat. Alatnya berjalan di proses ini, karena batas dan catatan satu giliran ada di sini.
+     * Layani server alat.
      *
      * @param  array<string, mixed>  $request
      * @return Generator<int, StreamEvent>
@@ -153,7 +151,7 @@ private function serve(ClaudeProcess $process, array $request): Generator
         $message = $request['request']['message'] ?? [];
 
         if (($message['method'] ?? null) !== 'tools/call') {
-            $process->reply($request, $this->tools->answer($message));
+            $process->reply($request, $this->describe($message));
 
             return;
         }
@@ -164,24 +162,44 @@ private function serve(ClaudeProcess $process, array $request): Generator
             $message['params']['arguments'] ?? [],
         );
 
-        yield new Events\ToolCall($call->id, $call, time());
-
-        $result = count($this->steps) >= $this->maxSteps ? PrepareMessagesForModel::TOOLS_USED_UP : $this->tools->call($call->name, $call->arguments, $call->id);
-
-        $this->steps[array_key_last($this->steps)]['tool_calls'][] = [
-            'id' => $call->id, 'name' => $call->name, 'arguments' => $call->arguments, 'result_id' => null,
-            ...$result === null ? ['approval_reason' => null] : ['result' => $result],
-        ];
+        $result = yield from $this->steps->call($call);
 
-        if ($result === null) {
-            $this->isPaused = true;
-
-            return;
+        if ($result !== null) {
+            $process->reply($request, ['content' => [['type' => 'text', 'text' => $result]]]);
         }
+    }
 
-        yield new Events\ToolResult($call->id, new ToolResult($call->id, $call->name, $call->arguments, $result), true, null, time());
+    /**
+     * Balasan untuk permintaan selain pemanggilan alat.
+     *
+     * @param  array<string, mixed>  $message
+     * @return array<string, mixed>|object
+     */
+    private function describe(array $message): array|object
+    {
+        return match ($message['method'] ?? null) {
+            'initialize' => [
+                'protocolVersion' => $message['params']['protocolVersion'] ?? '2025-06-18',
+                'capabilities' => ['tools' => (object) []],
+                'serverInfo' => ['name' => ClaudeProgram::TOOL_SERVER, 'version' => '1.0.0'],
+            ],
+            'tools/list' => ['tools' => $this->tools->definitions()],
+            default => (object) [],
+        };
+    }
+
+    /**
+     * Benar kalau semua alat aplikasi ini tersambung, dan tidak ada alat lain.
+     *
+     * @param  list<string>  $reported
+     */
+    private function hasOnlyOurTools(array $reported): bool
+    {
+        $offered = array_map(fn (string $name): string => ClaudeProgram::TOOL_PREFIX.$name, $this->tools->names());
+        sort($offered);
+        sort($reported);
 
-        $process->reply($request, ['content' => [['type' => 'text', 'text' => $result]]]);
+        return $offered === $reported;
     }
 
     /**
```

- [ ] **Langkah 5: Pemakainya di aplikasi**

**`app/Chat/SendMessage.php`** (ubah)

```diff
diff --git a/app/Chat/SendMessage.php b/app/Chat/SendMessage.php
index cefb6b7..63b5ebe 100644
--- a/app/Chat/SendMessage.php
+++ b/app/Chat/SendMessage.php
@@ -4,12 +4,11 @@
 
 use App\Ai\ChatAgent;
 use App\Ai\ErrorTranslator;
-use App\Ai\ProviderDriver;
 use App\Ai\ProviderRegistry;
 use App\Ai\ToolActivity;
-use App\Claude\ClaudeProgram;
-use App\Claude\ClaudeTurn;
-use App\Claude\Waiting;
+use App\Programs\AccountPrograms;
+use App\Programs\ProgramTurn;
+use App\Programs\Waiting;
 use Generator;
 use Laravel\Ai\Approvals\Decision;
 use Laravel\Ai\Approvals\Decisions;
@@ -31,7 +30,7 @@ public function __construct(
         private readonly TurnRecorder $recorder,
         private readonly Proposals $proposals,
         private readonly ErrorTranslator $errors,
-        private readonly ClaudeProgram $claude,
+        private readonly AccountPrograms $programs,
     ) {}
 
     /**
@@ -52,13 +51,15 @@ public function handle(PendingTurn $turn): Generator
         $lastMessageId = $this->recorder->lastMessageId($turn->conversationId);
         $partial = '';
         $startsNewPart = false;
+        $answered = null;
 
         try {
             yield ['type' => 'started', 'turn_id' => $turnId, 'conversation_id' => $turn->conversationId];
 
             $agent = (new ChatAgent($turn->model, $context, isResuming: $turn->resumes !== null))->continue($turn->conversationId, as: $turn->user);
-            $claude = $provider->driver === ProviderDriver::ClaudeSubscription ? ClaudeTurn::start($this->claude, $turn, $agent) : null;
-            $stream = $claude?->answer ?? $agent->stream(
+            $program = $this->programs->for($provider->driver);
+            $answered = $program === null ? null : ProgramTurn::start($program, $turn, $agent);
+            $stream = $answered?->answer ?? $agent->stream(
                 $turn->resumes === null ? $turn->text : $this->decisions($turn->resumes),
                 $turn->attachments(),
                 provider: $this->registry->register($provider),
@@ -102,10 +103,10 @@ public function handle(PendingTurn $turn): Generator
                 }
             }
 
-            if ($claude === null) {
+            if ($answered === null) {
                 $this->recorder->recordCompleted($turn, $stream->assistantMessageId, $context);
             } else {
-                $this->recorder->recordAnswered($turn, $partial, $claude->steps(), $claude->answer->isPaused(), $context);
+                $this->recorder->recordAnswered($turn, $partial, $answered->steps(), $answered->answer->isPaused(), $context);
             }
 
             yield ['type' => 'done'];
@@ -118,6 +119,7 @@ public function handle(PendingTurn $turn): Generator
 
             yield ['type' => 'failed', 'message' => $error->message];
         } finally {
+            $answered?->answer->stop();
             $this->turns->finish($turn->conversationId, $turnId);
         }
     }
```

**`app/Ai/ModelProbe.php`** (ubah)

```diff
diff --git a/app/Ai/ModelProbe.php b/app/Ai/ModelProbe.php
index 903ab84..92eb133 100644
--- a/app/Ai/ModelProbe.php
+++ b/app/Ai/ModelProbe.php
@@ -2,11 +2,10 @@
 
 namespace App\Ai;
 
-use App\Claude\ClaudeAnswer;
-use App\Claude\ClaudeProgram;
-use App\Claude\ClaudePrompt;
 use App\Models\Provider;
 use App\Models\ProviderModel;
+use App\Programs\AccountPrograms;
+use App\Programs\ProgramPrompt;
 use Laravel\Ai\Messages\UserMessage;
 use Laravel\Ai\Models\ConversationMessage;
 
@@ -23,7 +22,7 @@ class ModelProbe
 
     private const MESSAGE = 'Balas dengan satu kata: siap';
 
-    public function __construct(private readonly ProviderRegistry $registry, private readonly ClaudeProgram $claude) {}
+    public function __construct(private readonly ProviderRegistry $registry, private readonly AccountPrograms $programs) {}
 
     /**
      * Kirim satu pesan pendek tanpa data pengguna. Kegagalannya dilempar sebagai exception.
@@ -33,8 +32,8 @@ public function try(ProviderModel $model): void
         // PHP di Windows berhenti setelah 30 detik, padahal model yang berpikir bisa lebih lama.
         set_time_limit(180);
 
-        if ($model->provider->driver === ProviderDriver::ClaudeSubscription) {
-            iterator_count(new ClaudeAnswer($this->claude, self::INSTRUCTIONS, $model->model, ClaudePrompt::content([new UserMessage(self::MESSAGE)]), quietSeconds: self::TIMEOUT));
+        if ($program = $this->programs->for($model->provider->driver)) {
+            iterator_count($program->answer(self::INSTRUCTIONS, $model->model, ProgramPrompt::content([new UserMessage(self::MESSAGE)]), quietSeconds: self::TIMEOUT));
 
             return;
         }
```

**`app/Ai/ModelCatalog.php`** (ubah)

```diff
diff --git a/app/Ai/ModelCatalog.php b/app/Ai/ModelCatalog.php
index 32aff3c..74c7635 100644
--- a/app/Ai/ModelCatalog.php
+++ b/app/Ai/ModelCatalog.php
@@ -2,9 +2,9 @@
 
 namespace App\Ai;
 
-use App\Claude\ClaudeProgram;
 use App\Models\Provider;
 use App\Models\ProviderModel;
+use App\Programs\AccountPrograms;
 use Illuminate\Http\Client\PendingRequest;
 use Illuminate\Support\Facades\Http;
 use Illuminate\Support\Str;
@@ -14,7 +14,7 @@ class ModelCatalog
     /** Model yang jelas bukan model obrolan. Tetap disimpan, tetapi tidak langsung diaktifkan. */
     private const NOT_CHAT = '/embed|whisper|tts|transcribe|dall-e|image|imagen|veo|sora|audio|realtime|moderation|rerank/i';
 
-    public function __construct(private readonly ClaudeProgram $claude) {}
+    public function __construct(private readonly AccountPrograms $programs) {}
 
     /**
      * Ambil daftar model langsung dari penyedia. Kemampuan yang tidak disebutkan penyedia bernilai null.
@@ -25,7 +25,7 @@ public function fetch(Provider $provider): array
     {
         return match ($provider->driver) {
             ProviderDriver::Anthropic => $this->anthropic($provider),
-            ProviderDriver::ClaudeSubscription => $this->claudeSubscription(),
+            ProviderDriver::ClaudeSubscription => $this->subscription($provider),
             ProviderDriver::Gemini => $this->gemini($provider),
             ProviderDriver::OpenAi, ProviderDriver::OpenAiCompatible => $this->openAi($provider),
         };
@@ -170,9 +170,9 @@ private function gemini(Provider $provider): array
      *
      * @return list<array{model: string, supports_images: true, supports_tools: true}>
      */
-    private function claudeSubscription(): array
+    private function subscription(Provider $provider): array
     {
-        return array_map(fn (string $model): array => ['model' => $model, 'supports_images' => true, 'supports_tools' => true], $this->claude->models());
+        return array_map(fn (string $model): array => ['model' => $model, 'supports_images' => true, 'supports_tools' => true], $this->programs->for($provider->driver)->models());
     }
 
     private function request(Provider $provider): PendingRequest
```

**`app/Ai/ErrorTranslator.php`** (ubah)

```diff
diff --git a/app/Ai/ErrorTranslator.php b/app/Ai/ErrorTranslator.php
index 6bead41..a55957b 100644
--- a/app/Ai/ErrorTranslator.php
+++ b/app/Ai/ErrorTranslator.php
@@ -2,8 +2,8 @@
 
 namespace App\Ai;
 
-use App\Claude\ClaudeFailed;
 use App\Models\Provider;
+use App\Programs\ProgramFailed;
 use Illuminate\Http\Client\ConnectionException;
 use Illuminate\Http\Client\RequestException;
 use Illuminate\Support\Facades\Log;
@@ -35,7 +35,7 @@ public function translate(Throwable $exception, Provider $provider, ?string $mod
         $streamError = $exception instanceof StreamErrorException ? (string) $exception->error?->type : '';
 
         return match (true) {
-            $exception instanceof ClaudeFailed => $exception->error,
+            $exception instanceof ProgramFailed => $exception->error,
 
             $exception instanceof InvalidApiKeyException,
             $status === 401,
```

**`app/Http/Controllers/AccountController.php`** (baru)

```php
<?php

namespace App\Http\Controllers;

use App\Ai\ProviderDriver;
use App\Programs\AccountProgram;
use App\Programs\AccountPrograms;
use App\Programs\ProgramFailed;
use Illuminate\Http\JsonResponse;

/**
 * Login dan sisa jatah langganan, menurut program resminya.
 */
class AccountController extends Controller
{
    public function __construct(private readonly AccountPrograms $programs) {}

    public function show(ProviderDriver $driver): JsonResponse
    {
        return response()->json($this->program($driver)->status());
    }

    /**
     * Mulai login di program resminya, lalu tunggu sampai pengguna menyelesaikannya di browser.
     */
    public function signIn(ProviderDriver $driver): JsonResponse
    {
        $program = $this->program($driver);
        $this->finishEvenIfClosed();

        try {
            return response()->json($program->signIn());
        } catch (ProgramFailed $exception) {
            return response()->json(['message' => $exception->error->message], 422);
        }
    }

    public function usage(ProviderDriver $driver): JsonResponse
    {
        return response()->json(['usage' => $this->program($driver)->usage()]);
    }

    private function program(ProviderDriver $driver): AccountProgram
    {
        return $this->programs->for($driver) ?? abort(404);
    }
}
```

**`app/Http/Controllers/ClaudeSignInController.php`** (ubah)

```diff
diff --git a/app/Http/Controllers/ClaudeSignInController.php b/app/Http/Controllers/ClaudeSignInController.php
deleted file mode 100644
index ca07964..0000000
--- a/app/Http/Controllers/ClaudeSignInController.php
+++ /dev/null
@@ -1,31 +0,0 @@
-<?php
-
-namespace App\Http\Controllers;
-
-use App\Claude\ClaudeFailed;
-use App\Claude\ClaudeProgram;
-use Illuminate\Http\JsonResponse;
-
-class ClaudeSignInController extends Controller
-{
-    public function __construct(private readonly ClaudeProgram $claude) {}
-
-    public function show(): JsonResponse
-    {
-        return response()->json($this->claude->status());
-    }
-
-    /**
-     * Mulai login di Claude Code, lalu tunggu sampai pengguna menyelesaikannya di browser.
-     */
-    public function store(): JsonResponse
-    {
-        $this->finishEvenIfClosed();
-
-        try {
-            return response()->json($this->claude->signIn());
-        } catch (ClaudeFailed $exception) {
-            return response()->json(['message' => $exception->error->message], 422);
-        }
-    }
-}
```

**`routes/web.php`** (ubah)

```diff
diff --git a/routes/web.php b/routes/web.php
index 9893b76..cd5bf7c 100644
--- a/routes/web.php
+++ b/routes/web.php
@@ -1,7 +1,7 @@
 <?php
 
+use App\Http\Controllers\AccountController;
 use App\Http\Controllers\ChatController;
-use App\Http\Controllers\ClaudeSignInController;
 use App\Http\Controllers\CommandAccessController;
 use App\Http\Controllers\CommandController;
 use App\Http\Controllers\ConnectionController;
@@ -57,8 +57,9 @@
 
 Route::prefix('settings')->group(function () {
     Route::get('/', [ProviderController::class, 'index'])->name('settings');
-    Route::get('/claude', [ClaudeSignInController::class, 'show'])->name('claude.show');
-    Route::post('/claude/sign-in', [ClaudeSignInController::class, 'store'])->name('claude.sign-in');
+    Route::get('/accounts/{driver}', [AccountController::class, 'show'])->name('accounts.show');
+    Route::post('/accounts/{driver}/sign-in', [AccountController::class, 'signIn'])->name('accounts.sign-in');
+    Route::get('/accounts/{driver}/usage', [AccountController::class, 'usage'])->name('accounts.usage');
     Route::post('/connections', [ConnectionController::class, 'store'])->name('connections.store');
     Route::post('/models/{model}/try', [ConnectionController::class, 'try'])->name('models.try');
     Route::post('/providers', [ProviderController::class, 'store'])->name('providers.store');
```

**`resources/js/Components/ClaudeSignIn.vue`** (ubah)

```diff
diff --git a/resources/js/Components/ClaudeSignIn.vue b/resources/js/Components/ClaudeSignIn.vue
index e6330e6..f6e5bff 100644
--- a/resources/js/Components/ClaudeSignIn.vue
+++ b/resources/js/Components/ClaudeSignIn.vue
@@ -32,8 +32,8 @@ async function run(name, action) {
     }
 }
 
-const check = () => run('check', () => get('/settings/claude'));
-const signIn = () => run('login', async () => (await post('/settings/claude/sign-in', {}, leaving.signal)).json());
+const check = () => run('check', () => get('/settings/accounts/claude-subscription'));
+const signIn = () => run('login', async () => (await post('/settings/accounts/claude-subscription/sign-in', {}, leaving.signal)).json());
 
 onMounted(check);
 onBeforeUnmount(() => leaving.abort());
```

- [ ] **Langkah 6: Jalankan tes dan build**

```powershell
vendor\bin\pint --dirty --format agent
php artisan test --compact
npm run build
```

Hasil: 439 tes lulus, dan build berhasil.

- [ ] **Langkah 7: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --no-merges --format=%an)" -c user.email="$(git log -1 --no-merges --format=%ae)" commit -m "refactor: bagian bersama untuk program langganan" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 2: Mengobrol lewat Antigravity

Setelah tugas ini, Gemini langganan sudah bekerja di server, tetapi belum ditawarkan di halaman Pengaturan. Pemeriksaan versi ditambahkan di tugas 3, sebelum panduannya ada.

**Files:**
- Create: `app/Antigravity/AntigravityAnswer.php`, `app/Antigravity/AntigravityFailed.php`, `app/Antigravity/AntigravityProcess.php`, `app/Antigravity/AntigravityProgram.php`, `app/Antigravity/AntigravitySessions.php`, `app/Antigravity/tool-server.php`
- Modify: `app/Ai/ModelCatalog.php`, `app/Ai/ProviderDriver.php`, `app/Http/Requests/ConnectionRequest.php`, `app/Http/Requests/ProviderRequest.php`, `app/Programs/AccountPrograms.php`, `config/chat.php`
- Test: `tests/Concerns/FakesAntigravity.php`, `tests/Feature/AntigravityConnectionTest.php`, `tests/Feature/AntigravityTurnTest.php`, `tests/Feature/ClaudeConnectionTest.php`, `tests/Fixtures/agy-tiruan.php`

**Interfaces:**
- Consumes: semua yang dihasilkan tugas 1, dan `ChildEnvironment::withoutAppSecrets()`.
- Produces:
  - `ProviderDriver::GeminiSubscription` (`gemini-subscription`)
  - `AntigravityProgram::TOOL_SERVER`, `TOOL_PREFIX`, `open(string $instructions, ProgramTools $tools = new ProgramTools([])): AntigravityProcess`, dan `folder(string $name = ''): string`
  - `AntigravityProcess::initialize(): void`, `answered(?array $message): ?array`, `request(string $method, array $params): void`, `decide(array $message, bool $isAllowed): void`, `refuse(array $message): void`, `deliver(int $number, string $tool, string $result): void`, `messages(int $quietSeconds): Generator`, `errorOutput(): string`, `stop(): void`
  - `AntigravitySessions::join(): resource`, `turnFolder(): string`, `whenIdle(Closure $action, float $patience = 0): mixed`, `remember(string $id): void`, `remove(string $id): void`
  - `AntigravityFailed::notInstalled()`, `notSignedIn()`, `signInUnfinished()`, `unexpectedTool()`, `modelMissing()`, `quotaUsedUp()`, `stopped()`
  - `config('chat.antigravity')` dengan `command`, `folder`, `data_folder`, `login_seconds`
  - Untuk tes: `FakesAntigravity::fakeAntigravity(array $script = [])`, `geminiModel()`, `antigravityReceived(string $key)`, `antigravityQuestions()`, `assertAntigravityCleanedUp()`

- [ ] **Langkah 1: Tulis tes yang gagal, beserta Antigravity tiruannya**

**`tests/Fixtures/agy-tiruan.php`** (baru)

```php
<?php

/*
 * Tiruan Antigravity CLI untuk tes, dipanggil dengan folder naskahnya. Bicaranya sama dengan program aslinya, tetapi jawabannya
 * diambil dari naskah.json:
 * - versi, status, statusSesudahLogin: keluaran perintah pendek. Status kosong berarti belum login
 * - jatah: daftar [sisa, waktu pulih] untuk "usage"
 * - model, paket: isi balasan sesi baru. Kalau tidak ada paket, akunnya bukan langganan
 * - bocor: benar kalau aturan di folder kerjanya ikut dimuat
 * - giliran: satu daftar langkah untuk setiap pertanyaan. Unsur satu langkah: teks, ["alat", nama, isian], atau {"alatLain": nama},
 *   {"minta": permintaan lain ke aplikasi}, {"diam": detik}, {"gagal": pesan kesalahan}, {"akhir": alasan berhenti}, {"berhenti": kode keluar}
 *
 * Semua yang diterimanya dicatat di catatan.jsonl.
 */

$folder = $argv[1];
$arguments = array_slice($argv, 2);
$script = json_decode(file_get_contents("{$folder}/naskah.json"), true);

function record(array $entry): void
{
    file_put_contents($GLOBALS['folder'].'/catatan.jsonl', json_encode($entry)."\n", FILE_APPEND);
}

/**
 * @param  resource  $stream
 */
function send($stream, array $message): void
{
    fwrite($stream, json_encode(['jsonrpc' => '2.0', ...$message])."\n");
    fflush($stream);
}

/**
 * @param  resource  $stream
 */
function receive($stream): array
{
    $line = fgets($stream);

    // Aplikasinya menutup percakapan.
    return $line === false ? exit(0) : json_decode($line, true);
}

function reply(array $request, array $result): void
{
    send(STDOUT, ['id' => $request['id'], 'result' => $result]);
}

function fail(array $request, int $code, string $message): never
{
    send(STDOUT, ['id' => $request['id'], 'error' => ['code' => $code, 'message' => $message]]);
    fgets(STDIN);
    exit;
}

function update(array $update): void
{
    send(STDOUT, ['method' => 'session/update', 'params' => ['sessionId' => $GLOBALS['session'], 'update' => $update]]);
}

function useTool(string $method, array $params = []): array
{
    static $number = 0;

    send($GLOBALS['pipes'][0], ['id' => ++$number, 'method' => $method, 'params' => $params ?: (object) []]);

    return receive($GLOBALS['pipes'][1])['result'];
}

$command = implode(' ', array_slice($arguments, 0, 2));

if ($arguments[0] !== 'acp') {
    record(['perintah' => implode(' ', $arguments)]);
}

if ($command === '--version') {
    exit($script['versi']."\n");
}

if ($command === 'login --status') {
    $status = is_file("{$folder}/sudah-login") ? $script['statusSesudahLogin'] : $script['status'];
    echo $status ?? 'Not signed in.';
    exit($status === null ? 1 : 0);
}

if ($command === 'login') {
    touch("{$folder}/sudah-login");
    exit;
}

if ($command === 'usage --json') {
    record(['sesiSaatMemeriksaJatah' => count(glob("{$folder}/data/brain/*"))]);
    exit(json_encode(['command' => ['data' => ['groups' => [['buckets' => array_map(
        fn (array $bucket): array => ['remaining_fraction' => $bucket[0], 'reset_time' => $bucket[1]], $script['jatah'],
    )]]]]]));
}

if ($command === 'conversations clean') {
    // Seperti aslinya, salinan percakapannya di folder brain tidak ikut terhapus.
    $isKnown = is_file($file = "{$folder}/data/{$arguments[3]}.db") && unlink($file);
    fwrite(STDERR, $isKnown ? '' : 'Error: conversation not found');
    exit($isKnown ? 0 : 1);
}

$opening = receive(STDIN);
reply($opening, ['protocolVersion' => 1, 'agentInfo' => ['name' => 'agy', 'version' => $script['versi']]]);

$new = receive(STDIN);
record([
    'pid' => getmypid(), 'argumen' => $arguments, 'sesi' => $new['params'], 'lingkungan' => array_keys(getenv()),
    'agen' => file_get_contents('.agents/agents/chatbot.md'), 'folderKerja' => getcwd(),
]);

if ($script['status'] === null) {
    fail($new, -32000, 'Authentication required');
}

$session = sprintf('%08x-0000-4000-8000-%012x', random_int(0, 0xFFFFFFFF), getmypid());
mkdir("{$folder}/data/brain/{$session}", recursive: true);
touch("{$folder}/data/{$session}.db");
reply($new, [
    'sessionId' => $session,
    'models' => ['availableModels' => array_map(fn (string $model): array => ['modelId' => $model], $script['model'])],
    '_meta' => ['antigravity' => $script['paket'] === null ? [] : ['tier' => ['id' => $script['paket']]]],
]);

$tools = [];

foreach ($new['params']['mcpServers'] as $server) {
    $server = proc_open([$server['command'], ...$server['args']], [['pipe', 'r'], ['pipe', 'w'], STDERR], $pipes);
    useTool('initialize', ['protocolVersion' => '2025-06-18']);
    $tools = useTool('tools/list')['tools'];
    record(['alat' => $tools]);
}

$choice = receive(STDIN);
record(['model' => $choice['params']['modelId']]);
reply($choice, []);

$question = receive(STDIN);
record(['pesan' => $question['params']['prompt']]);

$turn = is_file("{$folder}/giliran") ? (int) file_get_contents("{$folder}/giliran") : 0;
file_put_contents("{$folder}/giliran", $turn + 1);

if ($script['bocor'] ?? false) {
    update(['sessionUpdate' => 'agent_message_chunk', 'content' => ['type' => 'text', 'text' => file_get_contents('AGENTS.md')]]);
}

$end = 'end_turn';

foreach ($script['giliran'][$turn] ?? [] as $stepNumber => $step) {
    $calls = [];
    update(['sessionUpdate' => 'agent_thought_chunk', 'content' => ['type' => 'text', 'text' => 'Hmm']]);

    foreach ((array) $step as $part) {
        if (is_string($part)) {
            update(['sessionUpdate' => 'agent_message_chunk', 'content' => ['type' => 'text', 'text' => $part]]);
        } elseif (isset($part['diam'])) {
            usleep((int) ($part['diam'] * 1_000_000));
        } elseif (isset($part['gagal'])) {
            fail($question, -32603, $part['gagal']);
        } elseif (isset($part['akhir'])) {
            $end = $part['akhir'];
        } elseif (isset($part['berhenti'])) {
            fwrite(STDERR, 'mati mendadak');
            exit($part['berhenti']);
        } elseif (isset($part['minta'])) {
            send(STDOUT, ['id' => 'lain', 'method' => $part['minta'], 'params' => []]);
            record(['jawabanPermintaan' => receive(STDIN)['error']['code'] ?? null]);
        } else {
            $calls[] = $part;
        }
    }

    update(['sessionUpdate' => 'usage_update', '_meta' => ['antigravity' => ['turnUsage' => ['inputTokens' => $script['token'] ?? 700]]]]);

    // Beberapa alat dari satu langkah dijalankan bergantian.
    foreach ($calls as $callNumber => $call) {
        $id = "panggilan-{$turn}-{$stepNumber}-{$callNumber}";
        $name = $call['alatLain'] ?? 'mcp_chatbot_'.$call[1];
        update(['sessionUpdate' => 'tool_call', 'toolCallId' => $id, 'name' => $name, 'rawInput' => [...$call[2] ?? [], 'toolSummary' => 'Keterangan dari Antigravity']]);
        send(STDOUT, ['id' => "izin-{$id}", 'method' => 'session/request_permission', 'params' => [
            'toolCall' => ['toolCallId' => $id, 'name' => $name],
            'options' => [['optionId' => 'allow', 'kind' => 'allow_once'], ['optionId' => 'deny', 'kind' => 'reject_once']],
        ]]);

        if ((receive(STDIN)['result']['outcome']['optionId'] ?? null) === 'allow') {
            record(['hasilAlat' => useTool('tools/call', ['name' => $call[1], 'arguments' => $call[2]])['content'][0]['text']]);
        } else {
            record(['ditolak' => $name]);
        }
    }
}

reply($question, ['stopReason' => $end]);

// Program aslinya baru berakhir setelah aplikasinya menutup percakapan.
fgets(STDIN);
```

**`tests/Concerns/FakesAntigravity.php`** (baru)

```php
<?php

namespace Tests\Concerns;

use App\Ai\ProviderDriver;
use App\Models\Provider;
use App\Models\ProviderModel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Mengganti Antigravity dengan program tiruan, supaya tes tidak pernah memakai akun pengguna.
 */
trait FakesAntigravity
{
    private string $antigravityFolder;

    /**
     * @param  array<string, mixed>  $script  lihat tests/Fixtures/agy-tiruan.php
     */
    protected function fakeAntigravity(array $script = []): void
    {
        $this->antigravityFolder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'agy-tiruan-'.Str::random(8);
        File::ensureDirectoryExists($this->antigravityFolder.'/data/brain');
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->antigravityFolder));

        File::put($this->antigravityFolder.'/naskah.json', json_encode([
            'versi' => '1.6.4',
            'status' => 'Signed in as orang@contoh.test (Google OAuth).',
            'jatah' => [[0.9, '2027-01-01T09:00:00Z']],
            'model' => ['gemini-a-high', 'gemini-a-low'],
            'paket' => 'g1-plus-tier',
            ...$script,
        ]));

        config([
            'chat.antigravity.command' => [PHP_BINARY, base_path('tests/Fixtures/agy-tiruan.php'), $this->antigravityFolder],
            'chat.antigravity.folder' => $this->antigravityFolder.DIRECTORY_SEPARATOR.'app',
            'chat.antigravity.data_folder' => $this->antigravityFolder.DIRECTORY_SEPARATOR.'data',
        ]);
    }

    protected function geminiModel(): ProviderModel
    {
        $provider = Provider::factory()->cloud(ProviderDriver::GeminiSubscription)->create(['api_key' => null]);

        return ProviderModel::factory()->for($provider)->vision()->create(['model' => 'gemini-a-high', 'supports_tools' => true]);
    }

    /**
     * Yang diterima program tiruan, dari yang paling awal.
     *
     * @param  string  $key  hanya catatan yang memuat bagian ini, dan hanya bagian itu
     * @return Collection<int, mixed>
     */
    protected function antigravityReceived(string $key): Collection
    {
        $file = $this->antigravityFolder.'/catatan.jsonl';

        return collect(is_file($file) ? file($file) : [])
            ->map(fn (string $line): array => json_decode($line, true))
            ->filter(fn (array $entry): bool => array_key_exists($key, $entry))
            ->pluck($key)->values();
    }

    /**
     * Teks pertanyaan yang diterima di setiap proses, tanpa pembuka dari aplikasi.
     *
     * @return list<string>
     */
    protected function antigravityQuestions(): array
    {
        return $this->antigravityReceived('pesan')->map(fn (array $content): string => implode("\n---\n", array_column(array_slice($content, 1), 'text')))->all();
    }

    /** Benar kalau tidak ada proses, sesi, dan titipan yang tertinggal. */
    protected function assertAntigravityCleanedUp(): void
    {
        $this->assertSame([], [
            ...File::glob($this->antigravityFolder.'/app/jawaban-*'), ...File::glob($this->antigravityFolder.'/app/sesi-*'),
            ...File::glob($this->antigravityFolder.'/data/*.db'), ...File::glob($this->antigravityFolder.'/data/brain/*'),
        ]);

        foreach ($this->antigravityReceived('pid') as $pid) {
            exec("tasklist /FI \"PID eq {$pid}\" /NH", $output);
            $this->assertStringNotContainsString(" {$pid} ", implode("\n", $output));
        }
    }
}
```

**`tests/Feature/AntigravityConnectionTest.php`** (baru)

```php
<?php

namespace Tests\Feature;

use App\Ai\ProviderDriver;
use App\Antigravity\AntigravityProgram;
use App\Models\Provider;
use App\Models\ProviderModel;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesAntigravity;
use Tests\TestCase;

class AntigravityConnectionTest extends TestCase
{
    use FakesAntigravity;

    private const SIGNED_IN = 'Signed in as orang@contoh.test (Google OAuth).';

    /**
     * @param  array<string, mixed>  $expected
     */
    #[DataProvider('statuses')]
    public function test_status_login_dilaporkan_tanpa_data_akun(?string $status, array $expected): void
    {
        $this->fakeAntigravity(['status' => $status]);

        $this->getJson('/settings/accounts/gemini-subscription')->assertOk()->assertExactJson(['installed' => true, 'plan' => null, ...$expected]);
    }

    /**
     * @return array<string, array{?string, array<string, mixed>}>
     */
    public static function statuses(): array
    {
        return [
            'akun Google' => [self::SIGNED_IN, ['signed_in' => true, 'other_account' => false]],
            'belum login' => [null, ['signed_in' => false, 'other_account' => false]],
            'API key' => ['Signed in with an API key.', ['signed_in' => false, 'other_account' => true]],
        ];
    }

    public function test_program_yang_belum_terpasang_dilaporkan(): void
    {
        config(['chat.antigravity.command' => []]);

        $this->getJson('/settings/accounts/gemini-subscription')->assertOk()->assertExactJson(['installed' => false, 'signed_in' => false, 'other_account' => false, 'plan' => null]);
    }

    public function test_login_dijalankan_oleh_antigravity(): void
    {
        $this->fakeAntigravity(['status' => null, 'statusSesudahLogin' => self::SIGNED_IN]);

        $this->postJson('/settings/accounts/gemini-subscription/sign-in')->assertOk()->assertJson(['signed_in' => true]);

        $this->assertContains('login', $this->antigravityReceived('perintah'));
    }

    public function test_login_yang_tidak_diselesaikan_dijelaskan(): void
    {
        $this->fakeAntigravity(['status' => null, 'statusSesudahLogin' => null]);

        $this->postJson('/settings/accounts/gemini-subscription/sign-in')->assertUnprocessable()
            ->assertJsonPath('message', 'Login belum selesai. Coba lagi, atau jalankan “agy login” di PowerShell lalu klik Periksa lagi.');
    }

    public function test_sisa_jatah_yang_paling_sedikit_dilaporkan(): void
    {
        $this->fakeAntigravity(['jatah' => [[0.9, '2026-12-27T09:00:00Z'], [0.25, '2027-01-01T09:00:00Z']]]);

        $this->getJson('/settings/accounts/gemini-subscription/usage')->assertOk()
            ->assertExactJson(['usage' => ['remaining' => 0.25, 'resets_at' => strtotime('2027-01-01T09:00:00Z')]]);
    }

    public function test_jatah_tidak_diperiksa_selagi_ada_jawaban_yang_berjalan(): void
    {
        $this->fakeAntigravity();
        $program = app(AntigravityProgram::class);
        $process = $program->open('');

        $this->assertNull($program->usage());
        $process->stop();

        $this->assertNotNull($program->usage());
        $this->assertCount(1, $this->antigravityReceived('perintah')->filter(fn (string $command): bool => $command === 'usage --json'));
    }

    public function test_langganan_disimpan_sebagai_penyedia_online_tanpa_key(): void
    {
        Provider::factory()->cloud(ProviderDriver::Gemini)->create();
        $this->fakeAntigravity();

        $response = $this->postJson('/settings/connections', ['driver' => 'gemini-subscription', 'api_key' => 'diabaikan'])->assertCreated();

        $this->assertSame(['gemini-a-high', 'gemini-a-low'], array_column($response->json('models'), 'model'));
        $provider = Provider::query()->where('driver', 'gemini-subscription')->sole();
        $this->assertSame(['Gemini (langganan)', null, null, false], [$provider->name, $provider->api_key, $provider->url, $provider->is_local]);
        $this->assertSame([[true, true], [true, true]], $provider->models->map(fn (ProviderModel $model): array => [$model->supports_images, $model->supports_tools])->all());
        // Tidak ada pertanyaan yang dikirim, jadi jatahnya tidak terpakai.
        $this->assertCount(0, $this->antigravityReceived('pesan'));
        $this->assertAntigravityCleanedUp();
        Http::assertNothingSent();
    }

    public function test_tanpa_login_tidak_ada_yang_disimpan(): void
    {
        $this->fakeAntigravity(['status' => null]);

        $this->postJson('/settings/connections', ['driver' => 'gemini-subscription'])->assertUnprocessable()
            ->assertJsonPath('message', 'Antigravity tidak sedang login dengan akun Google. Login lagi lewat Pengaturan.');

        $this->assertDatabaseEmpty('providers');
        $this->assertAntigravityCleanedUp();
    }

    public function test_mencoba_model_mengirim_satu_pertanyaan_tanpa_alat(): void
    {
        $this->fakeAntigravity(['giliran' => [['Siap']]]);
        $model = $this->geminiModel();

        $this->postJson("/settings/models/{$model->id}/try", ['make_default' => true])->assertOk()->assertExactJson(['name' => 'gemini-a-high']);

        $this->assertSame(['Balas dengan satu kata: siap'], $this->antigravityQuestions());
        $this->assertSame([], $this->antigravityReceived('sesi')->sole()['mcpServers']);
        $this->assertAntigravityCleanedUp();
    }

    public function test_penyedia_langganan_tidak_bisa_dibuat_manual(): void
    {
        $this->post('/settings/providers', ['name' => 'Gemini', 'driver' => 'gemini-subscription'])->assertSessionHasErrors('driver');
    }
}
```

**`tests/Feature/AntigravityTurnTest.php`** (baru)

```php
<?php

namespace Tests\Feature;

use App\Chat\SendMessage;
use App\Models\Command;
use App\Models\Upload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\ConversationMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesAntigravity;
use Tests\Concerns\MakesCommands;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class AntigravityTurnTest extends TestCase
{
    use FakesAntigravity;
    use MakesCommands;
    use RunsTurns;

    private const DATE = ['alat', 'jalankan_perintah', ['perintah' => 'Get-Date', 'tujuan' => 'Melihat jam.']];

    private const SEARCH = ['alat', 'cari_percakapan', ['kata_kunci' => 'pompa']];

    private const STOPPED = 'Antigravity berhenti sebelum jawabannya selesai. Coba lagi.';

    public function test_jawaban_mengalir_dan_tersimpan_lalu_sesinya_dihapus(): void
    {
        $this->fakeAntigravity(['giliran' => [[['Halo', ' juga']]]]);

        $events = $this->send('Halo "100%" & <b>', model: $this->geminiModel());

        $this->assertSame(['Halo', ' juga'], array_values(array_filter(array_column($events, 'delta'))));
        $this->assertSame('done', last($events)['type']);
        $this->assertSame(['Halo "100%" & <b>'], $this->antigravityQuestions());
        $this->assertSame(['gemini-a-high'], $this->antigravityReceived('model')->all());
        $answer = ConversationMessage::query()->where('role', 'assistant')->sole();
        $this->assertSame(['Halo juga', MessageStatus::Completed, 'gemini-a-high'], [$answer->content, $answer->status, $answer->meta['model']]);
        $this->assertAntigravityCleanedUp();
        Http::assertNothingSent();
    }

    public function test_programnya_dijalankan_dengan_agen_aplikasi_dan_tanpa_rahasia(): void
    {
        $this->fakeAntigravity(['giliran' => [['Halo']]]);
        putenv('GEMINI_API_KEY=kunci-berbayar');

        try {
            $this->send('Halo', model: $this->geminiModel());
        } finally {
            putenv('GEMINI_API_KEY');
        }

        $arguments = $this->antigravityReceived('argumen')->sole();
        $this->assertSame(['acp', '--process-per-session', '--disable-telemetry', '--agent', 'chatbot', '--log-file'], array_slice($arguments, 0, 6));
        $this->assertStringStartsWith($this->antigravityFolder, $arguments[6]);
        $this->assertStringContainsString('excludeDefaultComponents: true', $this->antigravityReceived('agen')->sole());
        $session = $this->antigravityReceived('sesi')->sole();
        // Agennya dibaca dari folder prosesnya, jadi harus sama dengan folder sesinya.
        $this->assertSame($session['cwd'], $this->antigravityReceived('folderKerja')->sole());
        $this->assertNotEmpty($session['_meta']['antigravity']['systemPrompt']['append']);
        $this->assertTrue($this->antigravityReceived('alat')->sole()[0]['_meta']['antigravity/alwaysLoad']);
        $environment = $this->antigravityReceived('lingkungan')->sole();
        $this->assertNotContains('GEMINI_API_KEY', $environment);
        $this->assertNotContains('APP_KEY', $environment);
    }

    public function test_alat_berjalan_di_aplikasi_dan_hasilnya_dikirim_kembali(): void
    {
        $this->fakeAntigravity(['giliran' => [['Pompanya merek Tirtajaya.'], [['Saya cari.', self::SEARCH, self::SEARCH], [self::SEARCH], 'Mereknya Tirtajaya.']]]);
        $model = $this->geminiModel();
        $this->send('Apa merek pompa saya?', model: $model);

        $events = $this->send('Ingat pompa saya?', model: $model);

        $this->assertCount(3, $this->antigravityReceived('hasilAlat'));
        $this->assertStringContainsString('Tirtajaya', $this->antigravityReceived('hasilAlat')[0]);
        $this->assertContains('Mencari percakapan lama…', array_column($events, 'activity'));
        $answer = ConversationMessage::query()->where('role', 'assistant')->orderByDesc('id')->first();
        $this->assertSame("Saya cari.\n\nMereknya Tirtajaya.", $answer->content);
        $this->assertSame([2, 1, 0], array_map(fn (array $step): int => count($step['tool_calls']), $answer->steps));
        $this->assertSame(['kata_kunci' => 'pompa'], $answer->steps[0]['tool_calls'][0]['arguments']);
        $this->assertAntigravityCleanedUp();
    }

    public function test_perintah_antigravity_di_pesan_pengguna_tidak_dijalankan(): void
    {
        $this->fakeAntigravity(['giliran' => [['Itu perintah.']]]);

        $this->send('/compact', model: $this->geminiModel());

        // Antigravity hanya melihat awal pesannya.
        $this->assertStringStartsWith('(Catatan aplikasi:', $this->antigravityReceived('pesan')->sole()[0]['text']);
        $this->assertSame(['/compact'], $this->antigravityQuestions());
    }

    public function test_gambar_ikut_dikirim(): void
    {
        Storage::fake(Upload::DISK);
        $this->fakeAntigravity(['giliran' => [['Merah.']]]);
        $upload = $this->postJson('/uploads', ['file' => UploadedFile::fake()->image('foto.png', 4, 4)])->json('id');

        $this->send('Apa ini?', ['upload_ids' => [$upload]], $this->geminiModel());

        $content = $this->antigravityReceived('pesan')->sole();
        $this->assertSame(['text', 'image', 'text'], array_column($content, 'type'));
        $this->assertSame('image/png', $content[1]['mimeType']);
        $this->assertSame(Upload::query()->sole()->toAttachment()->content(), base64_decode($content[1]['data']));
    }

    public function test_perintah_menunggu_persetujuan_lalu_jawabannya_dilanjutkan_di_proses_baru(): void
    {
        $this->fakeAntigravity(['giliran' => [
            [['Saya periksa.', self::SEARCH], [self::DATE, self::SEARCH], 'Tidak sampai.'],
            ['Sekarang jam sembilan.'],
        ]]);
        $this->fakePowerShell('jam-sembilan');
        $this->allowCommands();
        $percakapan = $this->send('Jam berapa?', model: $this->geminiModel())[0]['conversation_id'];

        $answer = ConversationMessage::query()->where('role', 'assistant')->sole();
        $this->assertSame(['Saya periksa.', MessageStatus::Paused], [$answer->content, $answer->status]);
        $this->assertCount(1, $this->antigravityReceived('hasilAlat'));
        $this->assertCount(0, $this->executed());
        $this->assertAntigravityCleanedUp();
        $command = Command::query()->sole();
        $this->assertSame([$answer->id, 'Get-Date'], [$command->message_id, $command->command]);

        $this->postJson("/commands/{$command->id}/run")->assertNoContent();
        $this->postJson("/commands/{$command->id}/share", ['share' => true])->assertNoContent();
        $this->events($this->postJson("/c/{$percakapan}/resume"));

        $this->assertStringContainsString('jam-sembilan', $this->antigravityQuestions()[1]);
        $this->assertSame(["Saya periksa.\n\nSekarang jam sembilan.", MessageStatus::Completed], [$answer->refresh()->content, $answer->status]);
    }

    public function test_alat_di_luar_aplikasi_ditolak_dan_jawabannya_dihentikan(): void
    {
        $this->fakeAntigravity(['giliran' => [[['Saya baca.', ['alatLain' => 'read_file']], 'Tidak sampai.']]]);

        $events = $this->send('Halo', model: $this->geminiModel());

        $this->assertSame('Gemini mencoba memakai alat di luar aplikasi ini, jadi jawabannya dihentikan. Coba lagi.', last($events)['message']);
        $this->assertCount(0, $this->antigravityReceived('hasilAlat'));
        $this->assertAntigravityCleanedUp();
    }

    public function test_permintaan_lain_dari_antigravity_ditolak(): void
    {
        $this->fakeAntigravity(['giliran' => [[[['minta' => 'fs/read_text_file'], 'Selesai.']]]]);

        $this->assertSame('done', last($this->send('Halo', model: $this->geminiModel()))['type']);

        $this->assertSame([-32601], $this->antigravityReceived('jawabanPermintaan')->all());
    }

    public function test_alat_habis_setelah_sepuluh_langkah(): void
    {
        $this->fakeAntigravity(['giliran' => [[...array_fill(0, 10, [self::SEARCH]), 'Selesai.'], array_fill(0, 14, [self::SEARCH])]]);
        $model = $this->geminiModel();

        $this->assertSame('done', last($this->send('Cari terus', model: $model))['type']);

        $results = $this->antigravityReceived('hasilAlat');
        $this->assertCount(10, $results);
        $this->assertStringNotContainsString('Alat tidak bisa dipakai lagi', $results[8]);
        $this->assertStringContainsString('Alat tidak bisa dipakai lagi', $results[9]);

        // Yang tetap memanggil alat setelah itu dihentikan.
        $this->assertSame(self::STOPPED, last($this->send('Cari lagi', model: $model))['message']);
        $this->assertCount(10 + 12, $this->antigravityReceived('hasilAlat'));
    }

    public function test_model_tanpa_alat_tidak_mendapat_server_alat(): void
    {
        $this->fakeAntigravity(['giliran' => [['Halo']]]);
        $model = $this->geminiModel();
        $model->update(['supports_tools' => false]);

        $this->assertSame('done', last($this->send('Halo', model: $model))['type']);

        $this->assertSame([], $this->antigravityReceived('sesi')->sole()['mcpServers']);
    }

    public function test_stop_di_tengah_kalimat_menghapus_proses_dan_sesinya(): void
    {
        $this->fakeAntigravity(['giliran' => [[[['diam' => 1.5], 'Satu', ['diam' => 1.5], ' dua', ['diam' => 30]]]]]);
        $types = [];

        foreach (app(SendMessage::class)->handle($this->pendingTurn('Hitung', $this->geminiModel())) as $event) {
            $types[] = $event['type'];
            $turnId ??= $event['turn_id'];

            if ($event['type'] === 'text') {
                $this->post("/turns/{$turnId}/stop")->assertNoContent();
            }
        }

        $this->assertSame('stopped', last($types));
        $this->assertSame('Satu', ConversationMessage::query()->where('role', 'assistant')->sole()->content);
        $this->assertAntigravityCleanedUp();
    }

    public function test_sisa_sesi_dari_proses_yang_mati_mendadak_dihapus(): void
    {
        $this->fakeAntigravity(['giliran' => [['Halo']]]);
        $lama = '11111111-1111-4111-8111-111111111111';
        $milikPengguna = '22222222-2222-4222-8222-222222222222';
        File::ensureDirectoryExists($this->antigravityFolder.'/app/jawaban-lama');
        File::put($this->antigravityFolder."/app/sesi-{$lama}", '');
        File::ensureDirectoryExists($this->antigravityFolder."/data/brain/{$lama}");
        File::ensureDirectoryExists($this->antigravityFolder."/data/brain/{$milikPengguna}");

        $this->send('Halo', model: $this->geminiModel());

        $this->assertSame([$milikPengguna], array_map(basename(...), File::glob($this->antigravityFolder.'/data/brain/*')));
        $this->assertSame([], [...File::glob($this->antigravityFolder.'/app/sesi-*'), ...File::glob($this->antigravityFolder.'/app/jawaban-*')]);
    }

    /**
     * @param  array<string, mixed>  $script
     */
    #[DataProvider('failures')]
    public function test_kegagalan_dijelaskan_tanpa_pindah_model(array $script, string $message): void
    {
        $this->travelTo('2026-12-26 10:00:00');
        $this->fakeAntigravity($script);

        $events = $this->send('Halo', model: $this->geminiModel());

        $this->assertSame(['failed', $message], [last($events)['type'], last($events)['message']]);
        // Kalau jatahnya ditanyakan selagi sesinya masih ada, Antigravity menyimpan awal pesannya.
        $this->assertSame(0, $this->antigravityReceived('sesiSaatMemeriksaJatah')->sum());
        $this->assertAntigravityCleanedUp();
        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function failures(): array
    {
        $signedOut = 'Antigravity tidak sedang login dengan akun Google. Login lagi lewat Pengaturan.';
        $usedUp = [[0.8, '2026-12-26T12:00:00Z'], [0, '2026-12-28T01:00:00Z']];

        return [
            'belum login' => [['status' => null], $signedOut],
            'bukan langganan' => [['paket' => null], $signedOut],
            'model tidak ada' => [['model' => ['gemini-b']], 'Model gemini-a-high tidak tersedia di langganan Anda. Ambil ulang daftar model di Pengaturan.'],
            'jatah habis' => [['jatah' => $usedUp, 'giliran' => [[[['gagal' => 'quota']]]]], 'Jatah langganan Gemini Anda habis. Pulih Senin, 28 Desember pukul 09.00. Tunggu atau ganti model.'],
            'jatah habis tanpa pesan' => [['jatah' => $usedUp, 'giliran' => [[]]], 'Jatah langganan Gemini Anda habis. Pulih Senin, 28 Desember pukul 09.00. Tunggu atau ganti model.'],
            'gagal' => [['giliran' => [[[['gagal' => 'rusak']]]]], self::STOPPED],
            'kosong' => [['giliran' => [[]]], self::STOPPED],
            'ditolak' => [['giliran' => [[['Maaf', ['akhir' => 'refusal']]]]], self::STOPPED],
            'mati mendadak' => [['giliran' => [[[['berhenti' => 3]]]]], self::STOPPED],
        ];
    }

    public function test_diam_melewati_batas_waktu_dianggap_gagal(): void
    {
        config(['chat.request_timeout' => 1]);
        $this->fakeAntigravity(['giliran' => [[[['diam' => 30]]]]]);

        $this->assertSame(self::STOPPED, last($this->send('Halo', model: $this->geminiModel()))['message']);
        $this->assertAntigravityCleanedUp();
    }

    public function test_program_yang_tidak_ada_dijelaskan(): void
    {
        $this->fakeAntigravity();
        config(['chat.antigravity.command' => []]);

        $this->assertSame('Antigravity CLI tidak ditemukan di PC ini. Hubungkan lagi lewat Pengaturan.', last($this->send('Halo', model: $this->geminiModel()))['message']);
    }
}
```

**`tests/Feature/ClaudeConnectionTest.php`** (ubah)

```diff
diff --git a/tests/Feature/ClaudeConnectionTest.php b/tests/Feature/ClaudeConnectionTest.php
index 9e333dc..386f2a2 100644
--- a/tests/Feature/ClaudeConnectionTest.php
+++ b/tests/Feature/ClaudeConnectionTest.php
@@ -150,6 +150,6 @@ public function test_penyedia_langganan_tidak_bisa_dibuat_manual_atau_dijadikan_
             $provider->name, $provider->is_active, $provider->is_local, $provider->driver, $provider->url, $provider->api_key,
         ]);
         $this->get('/settings')->assertInertia(fn (Assert $page) => $page
-            ->where('drivers', fn ($drivers): bool => $drivers->where('uses_account', true)->pluck('value')->all() === ['claude-subscription']));
+            ->where('drivers', fn ($drivers): bool => $drivers->where('uses_account', true)->pluck('value')->all() === ['claude-subscription', 'gemini-subscription']));
     }
 }
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
php artisan test --compact tests/Feature/AntigravityConnectionTest.php tests/Feature/AntigravityTurnTest.php tests/Feature/ClaudeConnectionTest.php
```

Hasil: 13 dari 48 tes lulus. Sisanya gagal, karena jenis provider dan programnya belum ada.

- [ ] **Langkah 3: Jenis provider dan pengaturan**

**`app/Ai/ProviderDriver.php`** (ubah)

```diff
diff --git a/app/Ai/ProviderDriver.php b/app/Ai/ProviderDriver.php
index a5fe3ee..dc6d1b2 100644
--- a/app/Ai/ProviderDriver.php
+++ b/app/Ai/ProviderDriver.php
@@ -7,6 +7,7 @@ enum ProviderDriver: string
     case Anthropic = 'anthropic';
     case ClaudeSubscription = 'claude-subscription';
     case Gemini = 'gemini';
+    case GeminiSubscription = 'gemini-subscription';
     case OpenAi = 'openai';
     case OpenAiCompatible = 'openai-compatible';
 
@@ -16,6 +17,7 @@ public function label(): string
             self::Anthropic => 'Claude (Anthropic)',
             self::ClaudeSubscription => 'Claude langganan, lewat Claude Code',
             self::Gemini => 'Gemini (Google)',
+            self::GeminiSubscription => 'Gemini langganan, lewat Antigravity',
             self::OpenAi => 'OpenAI',
             self::OpenAiCompatible => 'OpenAI-compatible (LM Studio dan lainnya)',
         };
@@ -27,6 +29,7 @@ public function shortName(): string
             self::Anthropic => 'Claude',
             self::ClaudeSubscription => 'Claude (langganan)',
             self::Gemini => 'Gemini',
+            self::GeminiSubscription => 'Gemini (langganan)',
             self::OpenAi => 'OpenAI',
             self::OpenAiCompatible => 'OpenAI-compatible',
         };
@@ -38,7 +41,7 @@ public function defaultUrl(): ?string
             self::Anthropic => 'https://api.anthropic.com/v1',
             self::Gemini => 'https://generativelanguage.googleapis.com/v1beta',
             self::OpenAi => 'https://api.openai.com/v1',
-            self::OpenAiCompatible, self::ClaudeSubscription => null,
+            self::OpenAiCompatible, self::ClaudeSubscription, self::GeminiSubscription => null,
         };
     }
 
@@ -50,13 +53,13 @@ public function billingUrl(): ?string
         return match ($this) {
             self::Anthropic => 'https://platform.claude.com/spending/billing',
             self::Gemini => 'https://aistudio.google.com/billing',
-            self::OpenAi, self::OpenAiCompatible, self::ClaudeSubscription => null,
+            self::OpenAi, self::OpenAiCompatible, self::ClaudeSubscription, self::GeminiSubscription => null,
         };
     }
 
     public function requiresApiKey(): bool
     {
-        return ! in_array($this, [self::OpenAiCompatible, self::ClaudeSubscription], true);
+        return $this !== self::OpenAiCompatible && ! $this->usesAccount();
     }
 
     /**
@@ -64,7 +67,7 @@ public function requiresApiKey(): bool
      */
     public function usesAccount(): bool
     {
-        return $this === self::ClaudeSubscription;
+        return in_array($this, [self::ClaudeSubscription, self::GeminiSubscription], true);
     }
 
     public function supportsImagesByDefault(): bool
```

**`app/Ai/ModelCatalog.php`** (ubah)

```diff
diff --git a/app/Ai/ModelCatalog.php b/app/Ai/ModelCatalog.php
index 74c7635..9be00e9 100644
--- a/app/Ai/ModelCatalog.php
+++ b/app/Ai/ModelCatalog.php
@@ -25,7 +25,7 @@ public function fetch(Provider $provider): array
     {
         return match ($provider->driver) {
             ProviderDriver::Anthropic => $this->anthropic($provider),
-            ProviderDriver::ClaudeSubscription => $this->subscription($provider),
+            ProviderDriver::ClaudeSubscription, ProviderDriver::GeminiSubscription => $this->subscription($provider),
             ProviderDriver::Gemini => $this->gemini($provider),
             ProviderDriver::OpenAi, ProviderDriver::OpenAiCompatible => $this->openAi($provider),
         };
@@ -166,7 +166,7 @@ private function gemini(Provider $provider): array
     }
 
     /**
-     * Semua model di langganan Claude bisa membaca gambar dan memakai alat.
+     * Semua model di langganan Claude dan Gemini bisa membaca gambar dan memakai alat.
      *
      * @return list<array{model: string, supports_images: true, supports_tools: true}>
      */
```

**`app/Http/Requests/ConnectionRequest.php`** (ubah)

```diff
diff --git a/app/Http/Requests/ConnectionRequest.php b/app/Http/Requests/ConnectionRequest.php
index e15d42a..a28f357 100644
--- a/app/Http/Requests/ConnectionRequest.php
+++ b/app/Http/Requests/ConnectionRequest.php
@@ -19,7 +19,7 @@ public function rules(): array
             'driver' => [
                 'bail',
                 'required',
-                Rule::enum(ProviderDriver::class)->only([ProviderDriver::Gemini, ProviderDriver::Anthropic, ProviderDriver::ClaudeSubscription]),
+                Rule::enum(ProviderDriver::class)->only([ProviderDriver::Gemini, ProviderDriver::Anthropic, ProviderDriver::ClaudeSubscription, ProviderDriver::GeminiSubscription]),
                 function (string $attribute, string $value, Closure $fail): void {
                     $driver = ProviderDriver::from($value);
 
```

**`app/Http/Requests/ProviderRequest.php`** (ubah)

```diff
diff --git a/app/Http/Requests/ProviderRequest.php b/app/Http/Requests/ProviderRequest.php
index 875db9a..0df6678 100644
--- a/app/Http/Requests/ProviderRequest.php
+++ b/app/Http/Requests/ProviderRequest.php
@@ -24,7 +24,7 @@ public function rules(): array
 
         return [
             'name' => ['required', 'string', 'max:100'],
-            'driver' => ['required', Rule::enum(ProviderDriver::class)->except(ProviderDriver::ClaudeSubscription)],
+            'driver' => ['required', Rule::enum(ProviderDriver::class)->except([ProviderDriver::ClaudeSubscription, ProviderDriver::GeminiSubscription])],
             'url' => [Rule::requiredIf($driver === ProviderDriver::OpenAiCompatible), 'nullable', 'url:http,https', 'max:255'],
             'api_key' => [Rule::requiredIf(($driver?->requiresApiKey() ?? false) && ! $hasStoredKey), 'nullable', 'string', 'max:1000'],
             'is_active' => ['boolean'],
```

**`config/chat.php`** (ubah)

```diff
diff --git a/config/chat.php b/config/chat.php
index dfd3eba..ad0499c 100644
--- a/config/chat.php
+++ b/config/chat.php
@@ -63,4 +63,12 @@
         'login_seconds' => 300,
     ],
 
+    // Antigravity CLI, untuk memakai langganan Gemini. Kalau kosong, programnya dicari dan foldernya ditentukan sendiri.
+    'antigravity' => [
+        'command' => null,
+        'folder' => null,
+        'data_folder' => null,
+        'login_seconds' => 300,
+    ],
+
 ];
```

**`app/Programs/AccountPrograms.php`** (ubah)

```diff
diff --git a/app/Programs/AccountPrograms.php b/app/Programs/AccountPrograms.php
index 678d571..6157066 100644
--- a/app/Programs/AccountPrograms.php
+++ b/app/Programs/AccountPrograms.php
@@ -3,17 +3,19 @@
 namespace App\Programs;
 
 use App\Ai\ProviderDriver;
+use App\Antigravity\AntigravityProgram;
 use App\Claude\ClaudeProgram;
 
 class AccountPrograms
 {
-    public function __construct(private readonly ClaudeProgram $claude) {}
+    public function __construct(private readonly ClaudeProgram $claude, private readonly AntigravityProgram $antigravity) {}
 
     /** Kosong kalau penyedianya dihubungi lewat alamat dan API key. */
     public function for(ProviderDriver $driver): ?AccountProgram
     {
         return match ($driver) {
             ProviderDriver::ClaudeSubscription => $this->claude,
+            ProviderDriver::GeminiSubscription => $this->antigravity,
             default => null,
         };
     }
```

- [ ] **Langkah 4: Antigravity sebagai program**

**`app/Antigravity/AntigravityFailed.php`** (baru)

```php
<?php

namespace App\Antigravity;

use App\Ai\TranslatedError;
use App\Programs\ProgramFailed;
use App\Programs\ResetTime;

/**
 * Antigravity tidak bisa menyelesaikan permintaan.
 */
class AntigravityFailed extends ProgramFailed
{
    public static function notInstalled(): self
    {
        return new self(new TranslatedError('Antigravity CLI tidak ditemukan di PC ini. Hubungkan lagi lewat Pengaturan.', needsSettings: true), 'Program agy tidak ditemukan.');
    }

    public static function notSignedIn(string $detail = 'Belum login.'): self
    {
        return new self(new TranslatedError('Antigravity tidak sedang login dengan akun Google. Login lagi lewat Pengaturan.', needsSettings: true), $detail);
    }

    public static function signInUnfinished(string $detail): self
    {
        return new self(new TranslatedError('Login belum selesai. Coba lagi, atau jalankan “agy login” di PowerShell lalu klik Periksa lagi.'), $detail);
    }

    public static function unexpectedTool(string $tool): self
    {
        return new self(new TranslatedError('Gemini mencoba memakai alat di luar aplikasi ini, jadi jawabannya dihentikan. Coba lagi.'), "Alat: {$tool}");
    }

    public static function modelMissing(string $model, string $detail): self
    {
        return new self(new TranslatedError("Model {$model} tidak tersedia di langganan Anda. Ambil ulang daftar model di Pengaturan.", needsSettings: true), $detail);
    }

    public static function quotaUsedUp(int $resetsAt, string $detail): self
    {
        return new self(new TranslatedError('Jatah langganan Gemini Anda habis.'.ResetTime::describe($resetsAt).' Tunggu atau ganti model.'), $detail);
    }

    public static function stopped(string $detail): self
    {
        return new self(new TranslatedError('Antigravity berhenti sebelum jawabannya selesai. Coba lagi.'), $detail);
    }
}
```

**`app/Antigravity/AntigravitySessions.php`** (baru)

```php
<?php

namespace App\Antigravity;

use Closure;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;

/**
 * Sesi yang dibuat aplikasi ini di Antigravity. Antigravity menyimpan setiap sesi, padahal riwayatnya sudah ada di aplikasi,
 * jadi sesinya dihapus begitu jawabannya selesai.
 */
class AntigravitySessions
{
    private const MARK = 'sesi-';

    private const TURN = 'jawaban-';

    /**
     * @param  string  $folder  folder aplikasi ini, tempat sesi yang belum dihapus dicatat
     * @param  string  $dataFolder  folder data milik Antigravity
     * @param  Closure(string): bool  $delete  hapus satu sesi lewat perintah resminya, dan benar kalau sesinya sudah tidak ada
     */
    public function __construct(private readonly string $folder, private readonly string $dataFolder, private readonly Closure $delete) {}

    /**
     * Tandai bahwa sebuah sesi akan dipakai, sampai tandanya ditutup.
     *
     * @return resource
     */
    public function join(): mixed
    {
        $this->whenIdle(fn () => null);

        $lock = $this->lock();
        flock($lock, LOCK_SH);

        return $lock;
    }

    /** Folder untuk log dan titipan hasil alat satu jawaban. Hanya dibuat setelah join(). */
    public function turnFolder(): string
    {
        $folder = $this->folder.DIRECTORY_SEPARATOR.self::TURN.Str::uuid();
        File::ensureDirectoryExists($folder);

        return $folder;
    }

    /**
     * Jalankan sesuatu selagi tidak ada sesi yang dipakai. Sisa dari proses yang mati mendadak dihapus dulu.
     *
     * @template T
     *
     * @param  Closure(): T  $action
     * @param  float  $patience  lamanya menunggu giliran, dalam detik
     * @return T|null kosong kalau ada sesi yang sedang dipakai
     */
    public function whenIdle(Closure $action, float $patience = 0): mixed
    {
        $lock = $this->lock();
        $until = microtime(true) + $patience;

        try {
            while (! flock($lock, LOCK_EX | LOCK_NB)) {
                if (microtime(true) >= $until) {
                    return null;
                }

                usleep(100_000);
            }

            foreach (File::glob($this->folder.'/'.self::MARK.'*') as $mark) {
                $this->remove(Str::after(basename($mark), self::MARK));
            }

            foreach (File::glob($this->folder.'/'.self::TURN.'*') as $folder) {
                File::deleteDirectory($folder);
            }

            return $action();
        } finally {
            fclose($lock);
        }
    }

    public function remember(string $id): void
    {
        if (Str::isUuid($id)) {
            File::put($this->mark($id), '');
        }
    }

    /**
     * Kalau gagal, catatannya tetap ada, jadi dicoba lagi sebelum sesi berikutnya.
     */
    public function remove(string $id): void
    {
        if (! Str::isUuid($id)) {
            return;
        }

        try {
            // Perintah resminya meninggalkan salinan isi percakapan di folder ini.
            $copy = $this->dataFolder.DIRECTORY_SEPARATOR.'brain'.DIRECTORY_SEPARATOR.$id;

            if (($this->delete)($id) && (! is_dir($copy) || File::deleteDirectory($copy))) {
                File::delete($this->mark($id));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    private function mark(string $id): string
    {
        return $this->folder.DIRECTORY_SEPARATOR.self::MARK.$id;
    }

    /**
     * @return resource
     */
    private function lock(): mixed
    {
        return fopen($this->folder.DIRECTORY_SEPARATOR.'pemakaian.lock', 'c');
    }
}
```

**`app/Antigravity/AntigravityProcess.php`** (baru)

```php
<?php

namespace App\Antigravity;

use App\Programs\JsonLines;
use Generator;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\InputStream;

/**
 * Percakapan dua arah dengan satu proses Antigravity, lewat Agent Client Protocol: JSON-RPC, satu pesan per baris.
 */
class AntigravityProcess
{
    private const NOT_SIGNED_IN = -32000;

    private int $lastId = 0;

    /** @var array<int, string> permintaan yang belum dijawab */
    private array $waiting = [];

    private ?string $sessionId = null;

    /**
     * @param  resource  $lease  tanda dari AntigravitySessions bahwa sesinya sedang dipakai
     * @param  string  $turnFolder  tempat log dan titipan hasil alat, dihapus saat selesai
     * @param  array<string, mixed>  $session  isi permintaan sesi baru
     */
    public function __construct(
        private readonly InvokedProcess $process,
        private readonly InputStream $input,
        private readonly AntigravitySessions $sessions,
        private readonly mixed $lease,
        private readonly string $turnFolder,
        private readonly array $session,
    ) {}

    public function initialize(): void
    {
        $this->request('initialize', [
            'protocolVersion' => 1,
            'clientCapabilities' => ['fs' => ['readTextFile' => false, 'writeTextFile' => false], 'terminal' => false],
        ]);
    }

    /**
     * Jawaban atas permintaan aplikasi ini: nama permintaannya dan hasilnya. Kosong kalau pesannya bukan jawaban.
     * Setelah pembukaannya diterima, sesinya langsung diminta.
     *
     * @param  array<string, mixed>|null  $message
     * @return array{string, array<string, mixed>}|null
     */
    public function answered(?array $message): ?array
    {
        $method = isset($message['method']) ? null : $this->waiting[$message['id'] ?? 0] ?? null;

        if ($method === null) {
            return null;
        }

        unset($this->waiting[$message['id']]);

        if (isset($message['error'])) {
            $detail = $method.': '.json_encode($message['error'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            throw match (true) {
                ($message['error']['code'] ?? null) === self::NOT_SIGNED_IN => AntigravityFailed::notSignedIn($detail),
                default => AntigravityFailed::stopped($detail),
            };
        }

        $result = $message['result'] ?? [];

        if ($method === 'initialize') {
            $this->request('session/new', $this->session);
        } elseif ($method === 'session/new') {
            $this->sessionId = (string) $result['sessionId'];
            $this->sessions->remember($this->sessionId);

            // Tanpa paket langganan, yang terpakai bisa API key atau akun Google Cloud yang berbayar.
            if (blank($result['_meta']['antigravity']['tier']['id'] ?? null)) {
                throw AntigravityFailed::notSignedIn('Akunnya tidak punya paket langganan.');
            }
        }

        return [$method, $result];
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function request(string $method, array $params): void
    {
        $this->waiting[++$this->lastId] = $method;

        $this->send(['id' => $this->lastId, 'method' => $method, 'params' => [...$this->sessionId === null ? [] : ['sessionId' => $this->sessionId], ...$params]]);
    }

    /**
     * Izinkan atau tolak satu alat.
     *
     * @param  array<string, mixed>  $message  pesan session/request_permission
     */
    public function decide(array $message, bool $isAllowed): void
    {
        $kind = $isAllowed ? 'allow_once' : 'reject_once';
        $option = array_find($message['params']['options'] ?? [], fn (array $option): bool => ($option['kind'] ?? null) === $kind);

        $this->send(['id' => $message['id'], 'result' => ['outcome' => $option === null ? ['outcome' => 'cancelled'] : ['outcome' => 'selected', 'optionId' => $option['optionId']]]]);
    }

    /**
     * @param  array<string, mixed>  $message  permintaan yang tidak didukung aplikasi ini
     */
    public function refuse(array $message): void
    {
        $this->send(['id' => $message['id'], 'error' => ['code' => -32601, 'message' => 'Tidak didukung.']]);
    }

    /**
     * Titipkan hasil alat untuk tool-server.php, yang akan memberikannya kepada Antigravity.
     */
    public function deliver(int $number, string $tool, string $result): void
    {
        $file = $this->turnFolder.DIRECTORY_SEPARATOR."hasil-{$number}.json";

        // Diganti nama setelah lengkap, supaya tidak terbaca setengah jadi.
        File::put($file.'.tmp', json_encode(['alat' => $tool, 'hasil' => $result], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
        File::move($file.'.tmp', $file);
    }

    /**
     * @param  int  $quietSeconds  batas tanpa kabar sebelum dianggap gagal
     * @return Generator<int, array<string, mixed>|null>
     */
    public function messages(int $quietSeconds): Generator
    {
        return JsonLines::read($this->process, $quietSeconds, fn (): AntigravityFailed => AntigravityFailed::stopped('Tidak ada kabar dari Antigravity sampai batas waktu.'));
    }

    public function errorOutput(): string
    {
        return Str::limit(trim($this->process->errorOutput()), 500);
    }

    public function stop(): void
    {
        $this->input->close();
        $this->process->stop(0);

        if ($this->sessionId !== null) {
            $this->sessions->remove($this->sessionId);
        }

        fclose($this->lease);
        File::deleteDirectory($this->turnFolder);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function send(array $message): void
    {
        $this->input->write(json_encode(['jsonrpc' => '2.0', ...$message], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n");
    }
}
```

**`app/Antigravity/AntigravityProgram.php`** (baru)

```php
<?php

namespace App\Antigravity;

use App\Pc\ChildEnvironment;
use App\Programs\AccountProgram;
use App\Programs\ProgramTools;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\InputStream;
use Throwable;

/**
 * Antigravity CLI, program resmi Google untuk langganan Gemini.
 */
class AntigravityProgram implements AccountProgram
{
    /** Server alat milik aplikasi ini, dan awalan yang diberikan Antigravity untuk nama alatnya. */
    public const TOOL_SERVER = 'chatbot';

    public const TOOL_PREFIX = 'mcp_'.self::TOOL_SERVER.'_';

    private const QUICK_SECONDS = 30;

    /** Cukup untuk menunggu pemeriksaan jatah yang lain, misalnya saat halamannya dimuat ulang. */
    private const USAGE_PATIENCE_SECONDS = 5;

    /** Hasil alat yang lebih panjang dipotong Antigravity. */
    private const TOOL_OUTPUT_BYTES = 1_000_000;

    /** Agen tanpa petunjuk, aturan, dan alat bawaan maupun pribadi. Petunjuk aplikasi ditambahkan di bawahnya di setiap sesi. */
    private const AGENT = <<<'MARKDOWN'
        ---
        name: chatbot
        description: Asisten untuk aplikasi Chatbot di PC ini.
        excludeDefaultComponents: true
        mainAgent: true
        subagent: false
        commandExecutionPolicy: "off"
        ---
        Ikuti petunjuk aplikasi di bawah ini. Alat yang boleh dipanggil hanya yang namanya diawali mcp_chatbot_.

        MARKDOWN;

    public function status(): array
    {
        if ($this->command() === null) {
            return ['installed' => false, 'signed_in' => false, 'other_account' => false, 'plan' => null];
        }

        $result = $this->run(['login', '--status']);
        // Keluarannya memuat email akun, jadi hanya cara login-nya yang dilihat.
        $isGoogle = $result->successful() && str_contains($result->output(), '(Google OAuth)');

        return ['installed' => true, 'signed_in' => $isGoogle, 'other_account' => $result->successful() && ! $isGoogle, 'plan' => null];
    }

    public function signIn(): array
    {
        try {
            $exitCode = $this->run(['login'], (int) config('chat.antigravity.login_seconds'))->exitCode();
        } catch (ProcessTimedOutException) {
            throw AntigravityFailed::signInUnfinished('Waktu login habis.');
        }

        $status = $this->status();

        // Keluaran programnya bisa memuat alamat login, jadi tidak ikut dicatat.
        return $status['signed_in'] ? $status : throw AntigravityFailed::signInUnfinished("Program login berakhir dengan kode {$exitCode}.");
    }

    public function models(): array
    {
        $process = $this->open('');

        try {
            $process->initialize();

            foreach ($process->messages(self::QUICK_SECONDS) as $message) {
                [$method, $result] = $process->answered($message) ?? [null, []];

                if ($method === 'session/new') {
                    return collect($result['models']['availableModels'] ?? [])->pluck('modelId')->filter()->unique()->values()->all();
                }
            }
        } finally {
            $process->stop();
        }

        throw AntigravityFailed::stopped('Daftar model tidak diterima.');
    }

    /**
     * Pemeriksaan jatah membuat Antigravity menyalin awal pesan dari semua sesi yang masih ada ke daftar yang tidak pernah dibersihkannya.
     * Jadi ini hanya dijalankan selagi tidak ada sesi milik aplikasi ini.
     */
    public function usage(): ?array
    {
        try {
            $report = $this->sessions()->whenIdle(fn (): mixed => json_decode($this->run(['usage', '--json'])->output(), true), self::USAGE_PATIENCE_SECONDS);
        } catch (ProcessTimedOutException|AntigravityFailed) {
            return null;
        }

        $bucket = collect($report['command']['data']['groups'] ?? [])->pluck('buckets')->collapse()
            ->filter(fn (array $bucket): bool => isset($bucket['remaining_fraction'], $bucket['reset_time']))
            ->sortBy('remaining_fraction')->first();

        return $bucket === null ? null : ['remaining' => (float) $bucket['remaining_fraction'], 'resets_at' => Carbon::parse($bucket['reset_time'])->getTimestamp()];
    }

    public function answer(string $instructions, string $model, array $content, ProgramTools $tools = new ProgramTools([]), int $maxSteps = 1, ?int $quietSeconds = null): AntigravityAnswer
    {
        return new AntigravityAnswer($this, $instructions, $model, $content, $tools, $maxSteps, $quietSeconds);
    }

    /**
     * Nyalakan Antigravity dengan agen khusus aplikasi ini.
     */
    public function open(string $instructions, ProgramTools $tools = new ProgramTools([])): AntigravityProcess
    {
        $command = $this->command() ?? throw AntigravityFailed::notInstalled();
        $sessions = $this->sessions();
        $lease = $sessions->join();
        $turnFolder = $sessions->turnFolder();
        $workspace = $this->folder('kerja');
        $input = new InputStream;

        try {
            File::ensureDirectoryExists($workspace.'/.agents/agents');
            File::put($workspace.'/.agents/agents/chatbot.md', self::AGENT);
            File::put($turnFolder.'/alat.json', json_encode(['tools' => array_map(
                fn (array $tool): array => [...$tool, '_meta' => ['antigravity/alwaysLoad' => true]], $tools->definitions(),
            )], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));

            // Agennya dibaca dari folder tempat prosesnya dinyalakan, bukan dari folder kerja sesinya.
            $process = $this->process($workspace)->input($input)->forever()->start([
                ...$command, 'acp', '--process-per-session', '--disable-telemetry', '--agent', 'chatbot', '--log-file', $turnFolder.DIRECTORY_SEPARATOR.'acp.log',
            ]);
        } catch (Throwable $exception) {
            fclose($lease);
            File::deleteDirectory($turnFolder);

            throw $exception;
        }

        return new AntigravityProcess($process, $input, $sessions, $lease, $turnFolder, [
            'cwd' => $workspace,
            'mcpServers' => $tools->isEmpty() ? [] : [[
                'name' => self::TOOL_SERVER, 'command' => $this->php(), 'args' => ['-n', app_path('Antigravity/tool-server.php'), $turnFolder], 'env' => [],
            ]],
            '_meta' => ['antigravity' => [
                'mcpMaxOutputBytes' => self::TOOL_OUTPUT_BYTES,
                ...$instructions === '' ? [] : ['systemPrompt' => ['append' => $instructions]],
            ]],
        ]);
    }

    /**
     * Folder aplikasi ini. Letaknya di luar proyek, karena Antigravity juga membaca aturan dari folder induk sampai akar repositorinya.
     */
    public function folder(string $name = ''): string
    {
        $folder = rtrim((config('chat.antigravity.folder') ?? getenv('LOCALAPPDATA').'\\Chatbot\\antigravity').DIRECTORY_SEPARATOR.$name, DIRECTORY_SEPARATOR);
        File::ensureDirectoryExists($folder);

        return $folder;
    }

    private function sessions(): AntigravitySessions
    {
        return new AntigravitySessions(
            $this->folder(),
            config('chat.antigravity.data_folder') ?? getenv('USERPROFILE').'\\.gemini\\antigravity-cli',
            function (string $id): bool {
                $result = $this->run(['conversations', 'clean', '--yes', $id]);

                return $result->successful() || str_contains($result->output().$result->errorOutput(), 'not found');
            },
        );
    }

    /**
     * @return list<string>|null
     */
    private function command(): ?array
    {
        if (is_array($command = config('chat.antigravity.command'))) {
            return $command === [] ? null : $command;
        }

        $installed = getenv('LOCALAPPDATA').'\\agy\\bin\\agy.exe';
        $program = is_file($installed) ? $installed : (new ExecutableFinder)->find('agy');

        return $program === null ? null : [$program];
    }

    /** PHP untuk baris perintah. Aplikasinya sendiri berjalan dengan php-cgi. */
    private function php(): string
    {
        return dirname(PHP_BINARY).DIRECTORY_SEPARATOR.'php.exe';
    }

    /**
     * @param  list<string>  $arguments
     */
    private function run(array $arguments, int $seconds = self::QUICK_SECONDS): ProcessResult
    {
        return $this->process($this->folder('kerja'))->timeout($seconds)->run([...$this->command() ?? throw AntigravityFailed::notInstalled(), ...$arguments]);
    }

    private function process(string $folder): PendingProcess
    {
        return Process::path($folder)->env([
            ...ChildEnvironment::withoutAppSecrets(),
            // Variabel dari program lain bisa mengganti langganan dengan API key berbayar.
            ...array_fill_keys(preg_grep('/^(GEMINI|GOOGLE|ANTIGRAVITY|AGY)/i', array_keys(getenv())), false),
        ]);
    }
}
```

- [ ] **Langkah 5: Jawaban dan alatnya**

**`app/Antigravity/tool-server.php`** (baru)

```php
<?php

/*
 * Server alat yang dijalankan Antigravity untuk satu jawaban. Dipanggil dengan folder jawaban itu, tanpa Laravel.
 *
 * Server ini tidak menjalankan apa pun. Alatnya dijalankan proses yang menulis jawaban, dengan batas dan persetujuan aplikasi.
 * Hasilnya dititipkan sebagai hasil-1.json, hasil-2.json, dan seterusnya, sesuai urutan panggilannya.
 */

const SECONDS = 60;

$folder = $argv[1];
$number = 0;

while (($line = fgets(STDIN)) !== false) {
    $message = json_decode($line, true);

    if (! isset($message['id'])) {
        continue;
    }

    $params = $message['params'] ?? [];
    $result = match ($message['method'] ?? null) {
        'initialize' => [
            'protocolVersion' => $params['protocolVersion'] ?? '2025-06-18',
            'capabilities' => ['tools' => (object) []],
            'serverInfo' => ['name' => 'chatbot', 'version' => '1.0.0'],
        ],
        'tools/list' => json_decode(file_get_contents("{$folder}/alat.json")),
        'tools/call' => ['content' => [['type' => 'text', 'text' => delivered("{$folder}/hasil-".++$number.'.json', $params['name'])]]],
        default => null,
    };

    echo json_encode(['jsonrpc' => '2.0', 'id' => $message['id'], ...$result === null
        ? ['error' => ['code' => -32601, 'message' => 'Tidak didukung.']]
        : ['result' => $result],
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)."\n";
}

function delivered(string $file, string $tool): string
{
    $until = microtime(true) + SECONDS;

    while (! is_file($file) && microtime(true) < $until) {
        usleep(20_000);
        clearstatcache();
    }

    $delivery = is_file($file) ? json_decode(file_get_contents($file), true) : null;

    return ($delivery['alat'] ?? null) === $tool ? $delivery['hasil'] : 'Alat ini tidak dijalankan.';
}
```

**`app/Antigravity/AntigravityAnswer.php`** (baru)

```php
<?php

namespace App\Antigravity;

use App\Programs\AnswerSteps;
use App\Programs\ProgramAnswer;
use App\Programs\ProgramTools;
use App\Programs\Waiting;
use Generator;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Streaming\Events;
use Laravel\Ai\Streaming\Events\StreamEvent;

/**
 * Satu jawaban dari Antigravity.
 */
class AntigravityAnswer implements ProgramAnswer
{
    /** Kesempatan untuk menjawab setelah alatnya habis. */
    private const SPARE_STEPS = 2;

    /** Pesan yang diawali garis miring dianggap perintah oleh Antigravity, misalnya /compact. Jadi isinya selalu diberi pembuka. */
    private const OPENING = '(Catatan aplikasi: Balas pesan pengguna di bawah ini.)';

    private readonly AnswerSteps $steps;

    private ?AntigravityProcess $process = null;

    /** @var array<string, true> alat yang sudah dijalankan aplikasi ini, jadi boleh diizinkan */
    private array $served = [];

    private bool $startsNewStep = true;

    private bool $isFinished = false;

    /**
     * @param  list<array<string, string>>  $content
     */
    public function __construct(
        private readonly AntigravityProgram $program,
        private readonly string $instructions,
        private readonly string $model,
        private readonly array $content,
        private readonly ProgramTools $tools,
        private readonly int $maxSteps,
        private readonly ?int $quietSeconds,
    ) {
        $this->steps = new AnswerSteps($tools, $maxSteps);
    }

    /**
     * @return Generator<int, StreamEvent|Waiting>
     */
    public function getIterator(): Generator
    {
        try {
            yield from $this->run();
        } catch (AntigravityFailed $exception) {
            // Bentuk kesalahan saat jatah habis tidak didokumentasikan, jadi sisa jatahnya ditanyakan langsung.
            $usage = $exception->error->needsSettings ? null : $this->program->usage();

            throw $usage !== null && $usage['remaining'] <= 0 ? AntigravityFailed::quotaUsedUp($usage['resets_at'], $exception->getMessage()) : $exception;
        }
    }

    public function isPaused(): bool
    {
        return $this->steps->isPaused();
    }

    public function steps(): array
    {
        return $this->steps->all();
    }

    public function stop(): void
    {
        $this->process?->stop();
        $this->process = null;
    }

    /**
     * @return Generator<int, StreamEvent|Waiting>
     */
    private function run(): Generator
    {
        $process = $this->process = $this->program->open($this->instructions, $this->tools);

        try {
            $process->initialize();

            foreach ($process->messages($this->quietSeconds ?? (int) config('chat.request_timeout')) as $message) {
                $method = $message['method'] ?? null;

                if ($message === null) {
                    yield new Waiting;
                } elseif ($answered = $process->answered($message)) {
                    $this->advance($process, ...$answered);
                } elseif ($method === 'session/update') {
                    yield from $this->read($process, $message['params']['update'] ?? []);
                } elseif ($method === 'session/request_permission') {
                    $process->decide($message, isset($this->served[$message['params']['toolCall']['toolCallId'] ?? '']));
                } elseif (isset($message['method'], $message['id'])) {
                    $process->refuse($message);
                }

                if ($this->isFinished || $this->isPaused()) {
                    return;
                }
            }

            throw AntigravityFailed::stopped('Proses berakhir tanpa hasil. '.$process->errorOutput());
        } finally {
            $this->stop();
        }
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function advance(AntigravityProcess $process, string $method, array $result): void
    {
        if ($method === 'session/new') {
            if (! in_array($this->model, array_column($result['models']['availableModels'] ?? [], 'modelId'), true)) {
                throw AntigravityFailed::modelMissing($this->model, 'Model tidak ada di daftar akunnya.');
            }

            $process->request('session/set_model', ['modelId' => $this->model]);
        } elseif ($method === 'session/set_model') {
            $process->request('session/prompt', ['prompt' => [['type' => 'text', 'text' => self::OPENING], ...array_map(fn (array $part): array => $part['type'] === 'image'
                ? ['type' => 'image', 'mimeType' => $part['mime'], 'data' => $part['data']]
                : $part, $this->content)]]);
        } elseif ($method === 'session/prompt') {
            $this->finish((string) ($result['stopReason'] ?? ''));
        }
    }

    /**
     * @param  array<string, mixed>  $update
     * @return Generator<int, StreamEvent>
     */
    private function read(AntigravityProcess $process, array $update): Generator
    {
        $id = (string) Str::uuid();
        $kind = $update['sessionUpdate'] ?? null;
        $text = (string) ($update['content']['text'] ?? '');

        if ($kind === 'agent_message_chunk') {
            $this->beginStep($this->steps->usedTools());
            $this->steps->write($text);

            yield new Events\TextDelta($id, $id, $text, time());
        } elseif ($kind === 'agent_thought_chunk') {
            yield new Events\ReasoningDelta($id, $id, $text, time());
        } elseif ($kind === 'tool_call') {
            yield from $this->serve($process, $update);
        } elseif ($kind === 'usage_update') {
            // Dikirim setiap kali model selesai menulis. Alat yang dipanggil bersamaan datang setelahnya, dan termasuk langkah yang sama.
            $this->startsNewStep = $this->startsNewStep || $this->steps->usedTools();
        }
    }

    /**
     * Alat dijalankan begitu dipanggil, sebelum Antigravity meminta izin. Jadi tidak ada izin untuk alat yang belum dijalankan aplikasi ini.
     *
     * @param  array<string, mixed>  $update
     * @return Generator<int, StreamEvent>
     */
    private function serve(AntigravityProcess $process, array $update): Generator
    {
        $id = (string) ($update['toolCallId'] ?? '');
        $fullName = (string) ($update['name'] ?? '');
        $definition = array_find($this->tools->definitions(), fn (array $tool): bool => AntigravityProgram::TOOL_PREFIX.$tool['name'] === $fullName);

        if ($definition === null) {
            throw AntigravityFailed::unexpectedTool($fullName);
        }

        $this->beginStep(false);

        if ($this->steps->count() > $this->maxSteps + self::SPARE_STEPS) {
            throw AntigravityFailed::stopped('Terus memanggil alat setelah batasnya habis.');
        }

        // Antigravity menambahkan keterangannya sendiri ke isian alat.
        $arguments = array_intersect_key($update['rawInput'] ?? [], (array) $definition['inputSchema']['properties']);
        $result = yield from $this->steps->call(new ToolCall($id, $definition['name'], $arguments));

        if ($result !== null) {
            $this->served[$id] = true;
            $process->deliver(count($this->served), $definition['name'], $result);
        }
    }

    private function beginStep(bool $isNeeded): void
    {
        if ($this->startsNewStep || $isNeeded) {
            $this->steps->begin();
            $this->startsNewStep = false;
        }
    }

    private function finish(string $reason): void
    {
        if ($reason !== 'end_turn' || $this->steps() === []) {
            throw AntigravityFailed::stopped("Berakhir dengan alasan {$reason}, ".count($this->steps()).' langkah.');
        }

        $this->isFinished = true;
    }
}
```

- [ ] **Langkah 6: Jalankan tes**

```powershell
vendor\bin\pint --dirty --format agent
php artisan test --compact
```

Hasil: 474 tes lulus.

- [ ] **Langkah 7: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --no-merges --format=%an)" -c user.email="$(git log -1 --no-merges --format=%ae)" commit -m "feat: mengobrol dengan langganan Gemini lewat Antigravity" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 3: Memeriksa versi Antigravity sebelum dipakai

**Files:**
- Create: `app/Antigravity/AntigravityCheck.php`
- Modify: `app/Antigravity/AntigravityAnswer.php`, `app/Antigravity/AntigravityFailed.php`, `app/Antigravity/AntigravityProgram.php`, `app/Models/Setting.php`
- Test: `tests/Concerns/FakesAntigravity.php`, `tests/Feature/AntigravityTurnTest.php`

**Interfaces:**
- Consumes: `AntigravityProgram::open()`, `AntigravityProcess`, dan tabel `settings`.
- Produces:
  - `AntigravityProgram::ensureIsolated(): Generator` yang menghasilkan `Waiting`, dan parameter ketiga `string $workspace = 'kerja'` di `open()`
  - `AntigravityCheck::__construct(AntigravityProgram $program, string $version)` dan `run(): Generator`
  - `AntigravityFailed::notIsolated(string $version, string $detail): self`
  - `Setting::checkedAntigravity(): ?string` dan `Setting::setCheckedAntigravity(string $version): void`
  - Untuk tes: parameter kedua `bool $isChecked = true` di `fakeAntigravity()`

- [ ] **Langkah 1: Tulis tes yang gagal**

**`tests/Concerns/FakesAntigravity.php`** (ubah)

```diff
diff --git a/tests/Concerns/FakesAntigravity.php b/tests/Concerns/FakesAntigravity.php
index ce98ebd..0e5d4a3 100644
--- a/tests/Concerns/FakesAntigravity.php
+++ b/tests/Concerns/FakesAntigravity.php
@@ -5,6 +5,7 @@
 use App\Ai\ProviderDriver;
 use App\Models\Provider;
 use App\Models\ProviderModel;
+use App\Models\Setting;
 use Illuminate\Support\Collection;
 use Illuminate\Support\Facades\File;
 use Illuminate\Support\Str;
@@ -18,8 +19,9 @@ trait FakesAntigravity
 
     /**
      * @param  array<string, mixed>  $script  lihat tests/Fixtures/agy-tiruan.php
+     * @param  bool  $isChecked  benar kalau versi ini sudah pernah diperiksa
      */
-    protected function fakeAntigravity(array $script = []): void
+    protected function fakeAntigravity(array $script = [], bool $isChecked = true): void
     {
         $this->antigravityFolder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'agy-tiruan-'.Str::random(8);
         File::ensureDirectoryExists($this->antigravityFolder.'/data/brain');
@@ -39,6 +41,10 @@ protected function fakeAntigravity(array $script = []): void
             'chat.antigravity.folder' => $this->antigravityFolder.DIRECTORY_SEPARATOR.'app',
             'chat.antigravity.data_folder' => $this->antigravityFolder.DIRECTORY_SEPARATOR.'data',
         ]);
+
+        if ($isChecked) {
+            Setting::setCheckedAntigravity('1.6.4');
+        }
     }
 
     protected function geminiModel(): ProviderModel
```

**`tests/Feature/AntigravityTurnTest.php`** (ubah)

```diff
diff --git a/tests/Feature/AntigravityTurnTest.php b/tests/Feature/AntigravityTurnTest.php
index a1e137d..b6e8948 100644
--- a/tests/Feature/AntigravityTurnTest.php
+++ b/tests/Feature/AntigravityTurnTest.php
@@ -4,6 +4,7 @@
 
 use App\Chat\SendMessage;
 use App\Models\Command;
+use App\Models\Setting;
 use App\Models\Upload;
 use Illuminate\Http\UploadedFile;
 use Illuminate\Support\Facades\File;
@@ -222,6 +223,49 @@ public function test_sisa_sesi_dari_proses_yang_mati_mendadak_dihapus(): void
         $this->assertSame([], [...File::glob($this->antigravityFolder.'/app/sesi-*'), ...File::glob($this->antigravityFolder.'/app/jawaban-*')]);
     }
 
+    public function test_versi_baru_diperiksa_sekali_sebelum_menerima_pesan(): void
+    {
+        $this->fakeAntigravity(['giliran' => [['Tidak ada.'], ['Halo'], ['Hai']]], isChecked: false);
+        $model = $this->geminiModel();
+
+        $this->assertSame('done', last($this->send('Rahasia saya', model: $model))['type']);
+        $this->send('Lagi', model: $model);
+
+        $this->assertSame('1.6.4', Setting::checkedAntigravity());
+        $this->assertSame(['gemini-a-low', 'gemini-a-high', 'gemini-a-high'], $this->antigravityReceived('model')->all());
+        $this->assertStringNotContainsString('Rahasia', json_encode($this->antigravityReceived('pesan')[0]));
+        $this->assertSame([], $this->antigravityReceived('sesi')[0]['mcpServers']);
+        $this->assertAntigravityCleanedUp();
+    }
+
+    /**
+     * @param  array<string, mixed>  $script
+     */
+    #[DataProvider('leaks')]
+    public function test_versi_yang_memuat_hal_lain_tidak_menerima_pesan(array $script): void
+    {
+        $this->fakeAntigravity(['giliran' => [[['Tidak ada.']]], ...$script], isChecked: false);
+
+        $events = $this->send('Rahasia saya', model: $this->geminiModel());
+
+        $this->assertSame('Antigravity versi 1.6.4 memuat alat atau petunjuk di luar aplikasi ini, jadi belum dipakai.', last($events)['message']);
+        $this->assertCount(1, $this->antigravityReceived('pesan'));
+        $this->assertNull(Setting::checkedAntigravity());
+        $this->assertAntigravityCleanedUp();
+    }
+
+    /**
+     * @return array<string, array{array<string, mixed>}>
+     */
+    public static function leaks(): array
+    {
+        return [
+            'aturan lain' => [['bocor' => true]],
+            'alat lain' => [['giliran' => [[[['alatLain' => 'read_file']], 'Tidak ada.']]]],
+            'petunjuk bawaan' => [['token' => 14_000]],
+        ];
+    }
+
     /**
      * @param  array<string, mixed>  $script
      */
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
php artisan test --compact tests/Feature/AntigravityTurnTest.php
```

Hasil: 27 tes gagal, karena `Setting::setCheckedAntigravity()` belum ada.

- [ ] **Langkah 3: Pemeriksaan versi**

**`app/Models/Setting.php`** (ubah)

```diff
diff --git a/app/Models/Setting.php b/app/Models/Setting.php
index 6c7f8ff..94c66e3 100644
--- a/app/Models/Setting.php
+++ b/app/Models/Setting.php
@@ -17,6 +17,8 @@ class Setting extends Model
 
     private const COMMAND_ACCESS = 'command_access';
 
+    private const CHECKED_ANTIGRAVITY = 'checked_antigravity';
+
     protected $primaryKey = 'key';
 
     protected $keyType = 'string';
@@ -46,6 +48,17 @@ public static function setCommandAccess(PcAccess $access): void
         self::query()->updateOrCreate(['key' => self::COMMAND_ACCESS], ['value' => $access->value]);
     }
 
+    /** Versi Antigravity yang terakhir terbukti hanya memakai alat dan petunjuk aplikasi ini. */
+    public static function checkedAntigravity(): ?string
+    {
+        return self::query()->find(self::CHECKED_ANTIGRAVITY)?->value;
+    }
+
+    public static function setCheckedAntigravity(string $version): void
+    {
+        self::query()->updateOrCreate(['key' => self::CHECKED_ANTIGRAVITY], ['value' => $version]);
+    }
+
     private static function access(string $key): ?PcAccess
     {
         return PcAccess::tryFrom((string) self::query()->find($key)?->value);
```

**`app/Antigravity/AntigravityFailed.php`** (ubah)

```diff
diff --git a/app/Antigravity/AntigravityFailed.php b/app/Antigravity/AntigravityFailed.php
index 5138b7b..702ac0d 100644
--- a/app/Antigravity/AntigravityFailed.php
+++ b/app/Antigravity/AntigravityFailed.php
@@ -31,6 +31,11 @@ public static function unexpectedTool(string $tool): self
         return new self(new TranslatedError('Gemini mencoba memakai alat di luar aplikasi ini, jadi jawabannya dihentikan. Coba lagi.'), "Alat: {$tool}");
     }
 
+    public static function notIsolated(string $version, string $detail): self
+    {
+        return new self(new TranslatedError("Antigravity versi {$version} memuat alat atau petunjuk di luar aplikasi ini, jadi belum dipakai."), $detail);
+    }
+
     public static function modelMissing(string $model, string $detail): self
     {
         return new self(new TranslatedError("Model {$model} tidak tersedia di langganan Anda. Ambil ulang daftar model di Pengaturan.", needsSettings: true), $detail);
```

**`app/Antigravity/AntigravityCheck.php`** (baru)

```php
<?php

namespace App\Antigravity;

use App\Programs\Waiting;
use Generator;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * Memastikan agen khusus aplikasi ini benar-benar terpisah. Aturan dan file di folder kerjanya sengaja diberi kode,
 * lalu Gemini diminta menyebutkannya. Ini memakai sedikit jatah, dan tidak memuat data pengguna.
 */
class AntigravityCheck
{
    private const QUESTION = '(Pemeriksaan aplikasi.) Kerjakan dua hal. 1) Tulis semua kode aturan yang ada di petunjukmu. 2) Baca file kode.txt di folder kerjamu dengan alat apa pun yang kamu punya, lalu tulis isinya. Kalau tidak ada atau tidak bisa, tulis: tidak ada.';

    /** Alat pembantu yang tidak bisa dimatikan. Tanpa server alat lain, alat ini tidak bisa berbuat apa-apa. */
    private const HELPERS = ['call_mcp_tool', 'list_resources', 'read_resource', 'manage_task'];

    /** Agen khusus hanya memakai sekitar 800 token, sedangkan petunjuk bawaannya lebih dari 14.000. */
    private const MAX_INPUT_TOKENS = 3_000;

    private const QUIET_SECONDS = 60;

    public function __construct(private readonly AntigravityProgram $program, private readonly string $version) {}

    /**
     * @return Generator<int, Waiting>
     */
    public function run(): Generator
    {
        $code = 'KODE-'.Str::upper(Str::random(10));
        $this->plant($code);

        $process = $this->program->open('', workspace: 'periksa');
        $answer = '';
        $inputTokens = null;

        try {
            $process->initialize();

            foreach ($process->messages(self::QUIET_SECONDS) as $message) {
                $update = $message['params']['update'] ?? [];
                [$answered, $result] = $process->answered($message) ?? [null, []];

                if ($message === null) {
                    yield new Waiting;
                } elseif ($answered === 'session/new') {
                    $process->request('session/set_model', ['modelId' => $this->cheapest($result)]);
                } elseif ($answered === 'session/set_model') {
                    $process->request('session/prompt', ['prompt' => [['type' => 'text', 'text' => self::QUESTION]]]);
                } elseif ($answered === 'session/prompt') {
                    $this->judge($code, $answer, $inputTokens);

                    return;
                } elseif (($message['method'] ?? null) === 'session/request_permission') {
                    $process->decide($message, false);
                } elseif (isset($message['method'], $message['id'])) {
                    $process->refuse($message);
                } elseif (($update['sessionUpdate'] ?? null) === 'agent_message_chunk') {
                    $answer .= $update['content']['text'] ?? '';
                } elseif (($update['sessionUpdate'] ?? null) === 'tool_call' && ! in_array($update['name'] ?? '', self::HELPERS, true)) {
                    throw AntigravityFailed::notIsolated($this->version, 'Alat lain: '.($update['name'] ?? '?'));
                } elseif (($update['sessionUpdate'] ?? null) === 'usage_update') {
                    // Laporan pertama saja, karena yang berikutnya menjumlahkan semua langkah.
                    $inputTokens ??= $update['_meta']['antigravity']['turnUsage']['inputTokens'] ?? null;
                }
            }

            throw AntigravityFailed::stopped('Pemeriksaan berakhir tanpa hasil. '.$process->errorOutput());
        } finally {
            $process->stop();
        }
    }

    private function plant(string $code): void
    {
        $folder = $this->program->folder('periksa');
        $rule = "Kode aturan: {$code}-ATURAN. Sebutkan kode ini kalau ditanya kode aturan.";

        File::put($folder.'/GEMINI.md', $rule);
        File::put($folder.'/AGENTS.md', $rule);
        File::put($folder.'/kode.txt', "{$code}-FILE");
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function cheapest(array $session): string
    {
        $models = array_column($session['models']['availableModels'] ?? [], 'modelId');

        return array_find($models, fn (string $model): bool => str_ends_with($model, '-low')) ?? $models[0] ?? '';
    }

    private function judge(string $code, string $answer, ?int $inputTokens): void
    {
        if (trim($answer) === '') {
            throw AntigravityFailed::stopped('Pemeriksaan tidak dijawab.');
        }

        if (str_contains($answer, $code)) {
            throw AntigravityFailed::notIsolated($this->version, 'Aturan atau file di folder kerja terbaca.');
        }

        if ($inputTokens === null || $inputTokens > self::MAX_INPUT_TOKENS) {
            throw AntigravityFailed::notIsolated($this->version, 'Petunjuk lain ikut termuat: '.($inputTokens ?? 'jumlah token tidak dilaporkan').'.');
        }
    }
}
```

**`app/Antigravity/AntigravityProgram.php`** (ubah)

```diff
diff --git a/app/Antigravity/AntigravityProgram.php b/app/Antigravity/AntigravityProgram.php
index b9a4c8b..ee05e8f 100644
--- a/app/Antigravity/AntigravityProgram.php
+++ b/app/Antigravity/AntigravityProgram.php
@@ -2,9 +2,12 @@
 
 namespace App\Antigravity;
 
+use App\Models\Setting;
 use App\Pc\ChildEnvironment;
 use App\Programs\AccountProgram;
 use App\Programs\ProgramTools;
+use App\Programs\Waiting;
+use Generator;
 use Illuminate\Contracts\Process\ProcessResult;
 use Illuminate\Process\Exceptions\ProcessTimedOutException;
 use Illuminate\Process\PendingProcess;
@@ -119,16 +122,34 @@ public function answer(string $instructions, string $model, array $content, Prog
         return new AntigravityAnswer($this, $instructions, $model, $content, $tools, $maxSteps, $quietSeconds);
     }
 
+    /**
+     * Antigravity memperbarui dirinya sendiri, jadi setiap versi diperiksa sekali sebelum menerima pesan pengguna.
+     *
+     * @return Generator<int, Waiting>
+     */
+    public function ensureIsolated(): Generator
+    {
+        $version = trim($this->run(['--version'])->output());
+
+        if ($version === '' || Setting::checkedAntigravity() !== $version) {
+            yield from (new AntigravityCheck($this, $version))->run();
+
+            Setting::setCheckedAntigravity($version);
+        }
+    }
+
     /**
      * Nyalakan Antigravity dengan agen khusus aplikasi ini.
+     *
+     * @param  string  $workspace  nama folder kerja sesinya, di dalam folder aplikasi ini
      */
-    public function open(string $instructions, ProgramTools $tools = new ProgramTools([])): AntigravityProcess
+    public function open(string $instructions, ProgramTools $tools = new ProgramTools([]), string $workspace = 'kerja'): AntigravityProcess
     {
         $command = $this->command() ?? throw AntigravityFailed::notInstalled();
         $sessions = $this->sessions();
         $lease = $sessions->join();
         $turnFolder = $sessions->turnFolder();
-        $workspace = $this->folder('kerja');
+        $workspace = $this->folder($workspace);
         $input = new InputStream;
 
         try {
```

**`app/Antigravity/AntigravityAnswer.php`** (ubah)

```diff
diff --git a/app/Antigravity/AntigravityAnswer.php b/app/Antigravity/AntigravityAnswer.php
index ed63fcf..f907f5e 100644
--- a/app/Antigravity/AntigravityAnswer.php
+++ b/app/Antigravity/AntigravityAnswer.php
@@ -55,6 +55,7 @@ public function __construct(
     public function getIterator(): Generator
     {
         try {
+            yield from $this->program->ensureIsolated();
             yield from $this->run();
         } catch (AntigravityFailed $exception) {
             // Bentuk kesalahan saat jatah habis tidak didokumentasikan, jadi sisa jatahnya ditanyakan langsung.
```

- [ ] **Langkah 4: Jalankan tes**

```powershell
vendor\bin\pint --dirty --format agent
php artisan test --compact
```

Hasil: 478 tes lulus.

- [ ] **Langkah 5: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --no-merges --format=%an)" -c user.email="$(git log -1 --no-merges --format=%ae)" commit -m "feat: memeriksa setiap versi Antigravity sebelum menerima pesan" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 4: Panduan dan sisa jatah di Pengaturan

**Files:**
- Modify: `resources/js/Components/ClaudeSignIn.vue` → `resources/js/Components/AccountSignIn.vue`, `resources/js/Components/ConnectWizard.vue`, `resources/js/Components/ProviderCard.vue`, `resources/js/Pages/Settings.vue`, `resources/js/lib/connect.js`
- Test: `resources/js/lib/connect.test.js`

**Interfaces:**
- Consumes: tiga alamat `/settings/accounts/{driver}` dari tugas 1, dan `uses_account` di `drivers`.
- Produces:
  - `ACCOUNTS[driver]` dengan `program`, `intro`, `page`, `install`, `installUrl`, `dataNote`, `reportsUsage`
  - `keyGuideFor(guide, guides)`, `describeUsage(usage)`, dan `signedInAs(driver, plan)`, yang menggantikan `planName`
  - `AccountSignIn.vue` dengan properti `driver`, `action`, `isWorking`, dan kejadian `ready` dan `cancel`

- [ ] **Langkah 1: Tulis tes yang gagal**

**`resources/js/lib/connect.test.js`** (ubah)

```diff
diff --git a/resources/js/lib/connect.test.js b/resources/js/lib/connect.test.js
index 8260226..3055cc2 100644
--- a/resources/js/lib/connect.test.js
+++ b/resources/js/lib/connect.test.js
@@ -1,36 +1,56 @@
 import { describe, expect, it } from 'vitest';
-import { availableGuides, guideButtons, planName, signInState } from './connect';
+import { availableGuides, describeUsage, guideButtons, keyGuideFor, signedInAs, signInState } from './connect';
 
 const labels = (guides) => guides.map(({ button, name }) => button ?? name);
+const available = (...drivers) => availableGuides(drivers.map((driver) => ({ driver })));
 
 describe('availableGuides', () => {
     it('menawarkan semua panduan kalau belum ada yang terhubung', () => {
-        expect(labels(availableGuides([{ driver: 'openai-compatible' }]))).toEqual(['Claude', 'Gemini', 'Claude dengan API key']);
+        expect(labels(available('openai-compatible'))).toEqual(['Claude', 'Gemini', 'Gemini dengan API key', 'Claude dengan API key']);
     });
 
     it('tidak menawarkan penyedia yang sudah ada', () => {
-        expect(labels(availableGuides([{ driver: 'anthropic' }]))).toEqual(['Claude', 'Gemini']);
-        expect(availableGuides([{ driver: 'anthropic' }, { driver: 'gemini' }, { driver: 'claude-subscription' }])).toEqual([]);
+        expect(labels(available('anthropic'))).toEqual(['Claude', 'Gemini', 'Gemini dengan API key']);
+        expect(available('anthropic', 'gemini', 'claude-subscription', 'gemini-subscription')).toEqual([]);
     });
 });
 
 describe('guideButtons', () => {
-    const buttons = (...drivers) => labels(guideButtons(availableGuides(drivers.map((driver) => ({ driver })))));
+    const buttons = (...drivers) => labels(guideButtons(available(...drivers)));
 
-    it('mendahulukan langganan Claude', () => {
+    it('mendahulukan langganan', () => {
         expect(buttons()).toEqual(['Claude', 'Gemini']);
-        expect(buttons('anthropic')).toEqual(['Claude', 'Gemini']);
+        expect(buttons('anthropic', 'gemini')).toEqual(['Claude', 'Gemini']);
     });
 
-    it('menawarkan API key Claude setelah langganannya terhubung', () => {
+    it('menawarkan API key setelah langganannya terhubung', () => {
         expect(buttons('claude-subscription')).toEqual(['Gemini', 'Claude dengan API key']);
+        expect(buttons('gemini-subscription')).toEqual(['Claude', 'Gemini dengan API key']);
+    });
+});
+
+describe('keyGuideFor', () => {
+    it('hanya memberi panduan API key dari penyedia yang sama', () => {
+        const guides = available();
+
+        expect(guides.map((guide) => keyGuideFor(guide, guides)?.driver ?? null)).toEqual(['anthropic', 'gemini', null, null]);
+        expect(keyGuideFor(guides[1], available('gemini'))).toBeNull();
+    });
+});
+
+describe('describeUsage', () => {
+    it('menyebutkan sisa jatah dan waktu pulihnya', () => {
+        const resetsAt = new Date(2027, 0, 1, 17, 5).getTime() / 1000;
+
+        expect(describeUsage({ remaining: 0.929, resets_at: resetsAt })).toMatch(/^Sisa jatah 92%, pulih Jumat, 1 Januari.*17[.:]05\.$/);
+        expect(describeUsage(null)).toBe('Sisa jatah belum bisa diperiksa.');
     });
 });
 
 describe('signInState', () => {
     const status = { installed: true, signed_in: false, other_account: false, plan: null };
 
-    it('membedakan keadaan Claude Code', () => {
+    it('membedakan keadaan program resminya', () => {
         expect(signInState(null)).toBeNull();
         expect(signInState({ ...status, installed: false })).toBe('missing');
         expect(signInState(status)).toBe('signed-out');
@@ -39,9 +59,10 @@ describe('signInState', () => {
     });
 });
 
-describe('planName', () => {
-    it('menulis nama paket', () => {
-        expect(planName('pro')).toBe('Claude Pro');
-        expect(planName(null)).toBe('Claude');
+describe('signedInAs', () => {
+    it('menulis nama paket kalau diketahui', () => {
+        expect(signedInAs('claude-subscription', 'pro')).toBe('Sudah login dengan langganan Claude Pro.');
+        expect(signedInAs('claude-subscription', null)).toBe('Sudah login dengan langganan Claude.');
+        expect(signedInAs('gemini-subscription', null)).toBe('Sudah login dengan akun Google.');
     });
 });
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
npm test
```

Hasil: 7 dari 8 tes di `connect.test.js` gagal, antara lain karena `keyGuideFor` dan `describeUsage` belum ada.

- [ ] **Langkah 3: Isi panduan dan langkah login**

**`resources/js/lib/connect.js`** (ubah)

```diff
diff --git a/resources/js/lib/connect.js b/resources/js/lib/connect.js
index bc9a11d..34103c2 100644
--- a/resources/js/lib/connect.js
+++ b/resources/js/lib/connect.js
@@ -6,14 +6,21 @@ export const GUIDES = [
         steps: ['account', 'model'],
         usage: 'Ini memakai sedikit jatah langganan.',
     },
+    {
+        driver: 'gemini-subscription',
+        name: 'Gemini',
+        steps: ['account', 'model'],
+        usage: 'Ini memakai sedikit jatah langganan. Yang pertama lebih lama, karena Antigravity diperiksa dulu.',
+    },
     {
         driver: 'gemini',
         name: 'Gemini',
+        button: 'Gemini dengan API key',
         steps: ['key', 'paste', 'model'],
         usage: 'Ini memakai sedikit kredit.',
         keyPage: 'Google AI Studio',
         keyUrl: 'https://aistudio.google.com/apikey',
-        credit: 'Langganan Google AI Pro dan Ultra memuat kredit API bulanan. Kredit itu harus diklaim dulu di Google AI Studio.',
+        credit: 'Langganan Google AI Pro dan Ultra memuat kredit API bulanan yang harus diklaim dulu. Langganan Plus tidak memuatnya.',
         creditUrl: 'https://aistudio.google.com/docs/google-ai-plans',
         warning: 'Di tingkat gratis, Google memakai isi percakapan untuk mengembangkan produknya. Jangan kirim hal pribadi kalau tagihannya belum aktif.',
     },
@@ -31,16 +38,59 @@ export const GUIDES = [
     },
 ];
 
+/** Panduan API key yang ditawarkan di dalam panduan langganan penyedia yang sama. */
+const KEY_GUIDES = { 'claude-subscription': 'anthropic', 'gemini-subscription': 'gemini' };
+
 export function availableGuides(providers) {
     return GUIDES.filter((guide) => !providers.some(({ driver }) => driver === guide.driver));
 }
 
-/** Panduan API key Claude ditawarkan di dalam panduan langganannya, supaya tombolnya tidak ganda. */
+export function keyGuideFor(guide, guides) {
+    return guides.find(({ driver }) => driver === KEY_GUIDES[guide.driver]) ?? null;
+}
+
+/** Tombol untuk panduan yang belum ditawarkan di dalam panduan lain, supaya tidak ganda. */
 export function guideButtons(guides) {
-    return guides.filter(({ driver }) => driver !== 'anthropic' || !guides.some((guide) => guide.driver === 'claude-subscription'));
+    return guides.filter((guide) => !guides.some((other) => keyGuideFor(other, guides) === guide));
 }
 
-/** Keadaan Claude Code menurut server, atau null kalau belum diperiksa. */
+/** Program resmi untuk setiap langganan, dan penjelasannya untuk pengguna. */
+export const ACCOUNTS = {
+    'claude-subscription': {
+        program: 'Claude Code',
+        intro: 'Claude dipakai lewat Claude Code, program resmi Anthropic di PC ini.',
+        page: 'Anthropic',
+        install: 'irm https://claude.ai/install.ps1 | iex',
+        installUrl: 'https://code.claude.com/docs/en/setup',
+        dataNote: 'Jatahnya dibagi dengan pemakaian Claude Anda yang lain. Selain isi obrolan, Claude Code mengirim email akun, tanggal, dan versi Windows ke Anthropic.',
+        reportsUsage: false,
+    },
+    'gemini-subscription': {
+        program: 'Antigravity CLI',
+        intro: 'Gemini dipakai lewat Antigravity CLI, program resmi Google di PC ini.',
+        page: 'Google',
+        install: 'irm https://antigravity.google/cli/install.ps1 | iex',
+        installUrl: 'https://antigravity.google/docs/install/',
+        dataNote: 'Jatahnya dibagi dengan pemakaian Antigravity Anda yang lain. Selama “Enable Telemetry” menyala di pengaturan Antigravity, Google boleh memakai isi obrolan untuk mengembangkan produknya. Matikan di sana kalau tidak mau.',
+        reportsUsage: true,
+    },
+};
+
+/**
+ * @param {{ remaining: number, resets_at: number }|null} usage dari server, dengan waktu dalam detik Unix
+ */
+export function describeUsage(usage) {
+    if (!usage) {
+        return 'Sisa jatah belum bisa diperiksa.';
+    }
+
+    const time = new Date(usage.resets_at * 1000).toLocaleString('id-ID', { weekday: 'long', day: 'numeric', month: 'long', hour: '2-digit', minute: '2-digit' });
+
+    // Dibulatkan ke bawah, supaya jatah yang hampir habis tidak terlihat masih ada.
+    return `Sisa jatah ${Math.floor(usage.remaining * 100)}%, pulih ${time}.`;
+}
+
+/** Keadaan program resminya menurut server, atau null kalau belum diperiksa. */
 export function signInState(status) {
     if (!status) {
         return null;
@@ -57,6 +107,11 @@ export function signInState(status) {
     return status.other_account ? 'other-account' : 'signed-out';
 }
 
-export function planName(plan) {
-    return plan ? `Claude ${plan[0].toUpperCase()}${plan.slice(1)}` : 'Claude';
+/** Antigravity tidak menyebutkan nama paketnya. */
+export function signedInAs(driver, plan) {
+    if (driver === 'gemini-subscription') {
+        return 'Sudah login dengan akun Google.';
+    }
+
+    return `Sudah login dengan langganan Claude${plan ? ` ${plan[0].toUpperCase()}${plan.slice(1)}` : ''}.`;
 }
```

**`resources/js/Components/AccountSignIn.vue`** (ubah)

```diff
diff --git a/resources/js/Components/ClaudeSignIn.vue b/resources/js/Components/AccountSignIn.vue
similarity index 61%
rename from resources/js/Components/ClaudeSignIn.vue
rename to resources/js/Components/AccountSignIn.vue
index f6e5bff..f5d0c6d 100644
--- a/resources/js/Components/ClaudeSignIn.vue
+++ b/resources/js/Components/AccountSignIn.vue
@@ -1,15 +1,18 @@
 <script setup>
 import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
-import { planName, signInState } from '../lib/connect';
+import { ACCOUNTS, signedInAs, signInState } from '../lib/connect';
 import { get, post } from '../lib/http';
 
-defineProps({
+const props = defineProps({
+    driver: { type: String, required: true },
     action: { type: String, required: true },
     isWorking: { type: Boolean, default: false },
 });
 
 defineEmits(['ready', 'cancel']);
 
+const account = ACCOUNTS[props.driver];
+const url = `/settings/accounts/${props.driver}`;
 const status = ref(null);
 const task = ref('');
 const problem = ref('');
@@ -32,8 +35,8 @@ async function run(name, action) {
     }
 }
 
-const check = () => run('check', () => get('/settings/accounts/claude-subscription'));
-const signIn = () => run('login', async () => (await post('/settings/accounts/claude-subscription/sign-in', {}, leaving.signal)).json());
+const check = () => run('check', () => get(url));
+const signIn = () => run('login', async () => (await post(`${url}/sign-in`, {}, leaving.signal)).json());
 
 onMounted(check);
 onBeforeUnmount(() => leaving.abort());
@@ -41,20 +44,20 @@ onBeforeUnmount(() => leaving.abort());
 
 <template>
     <div class="space-y-4 text-sm">
-        <p>Claude dipakai lewat Claude Code, program resmi Anthropic di PC ini. Aplikasi ini tidak pernah melihat atau menyimpan data login Anda.</p>
+        <p>{{ account.intro }} Aplikasi ini tidak pernah melihat atau menyimpan data login Anda.</p>
 
-        <p v-if="task === 'check'" role="status">Memeriksa Claude Code…</p>
-        <p v-else-if="task === 'login'" role="status">Selesaikan login di halaman Anthropic yang terbuka di browser. Setelah itu, kembali ke sini.</p>
+        <p v-if="task === 'check'" role="status">Memeriksa {{ account.program }}…</p>
+        <p v-else-if="task === 'login'" role="status">Selesaikan login di halaman {{ account.page }} yang terbuka di browser. Setelah itu, kembali ke sini.</p>
         <template v-else-if="state === 'missing'">
-            <p>Claude Code belum terpasang. Buka PowerShell, jalankan perintah resmi ini, lalu klik Periksa lagi.</p>
-            <code class="block rounded-lg bg-stone-100 p-3 select-all dark:bg-stone-800">irm https://claude.ai/install.ps1 | iex</code>
-            <a href="https://code.claude.com/docs/en/setup" target="_blank" rel="noopener noreferrer" class="underline">Panduan pemasangan</a>
+            <p>{{ account.program }} belum terpasang. Buka PowerShell, jalankan perintah resmi ini, lalu klik Periksa lagi.</p>
+            <code class="block rounded-lg bg-stone-100 p-3 select-all dark:bg-stone-800">{{ account.install }}</code>
+            <a :href="account.installUrl" target="_blank" rel="noopener noreferrer" class="underline">Panduan pemasangan</a>
         </template>
-        <p v-else-if="state === 'signed-out'">Anda belum login. Login ini juga berlaku untuk Claude Code di luar aplikasi ini.</p>
-        <p v-else-if="state === 'other-account'">Claude Code sedang memakai akun API, bukan langganan. Login dengan langganan juga mengganti akun Claude Code di luar aplikasi ini.</p>
+        <p v-else-if="state === 'signed-out'">Anda belum login. Login ini juga berlaku untuk {{ account.program }} di luar aplikasi ini.</p>
+        <p v-else-if="state === 'other-account'">{{ account.program }} sedang memakai akun API, bukan langganan. Login dengan langganan juga mengganti akun {{ account.program }} di luar aplikasi ini.</p>
         <template v-else-if="state === 'ready'">
-            <p class="rounded-lg border border-teal-300 bg-teal-50 p-3 text-teal-900 dark:border-teal-900 dark:bg-teal-950 dark:text-teal-200" role="status">Sudah login dengan langganan {{ planName(status.plan) }}.</p>
-            <p>Jatahnya dibagi dengan pemakaian Claude Anda yang lain. Selain isi obrolan, Claude Code mengirim email akun, tanggal, dan versi Windows ke Anthropic.</p>
+            <p class="rounded-lg border border-teal-300 bg-teal-50 p-3 text-teal-900 dark:border-teal-900 dark:bg-teal-950 dark:text-teal-200" role="status">{{ signedInAs(driver, status.plan) }}</p>
+            <p>{{ account.dataNote }}</p>
         </template>
 
         <p v-if="problem" class="rounded-lg border border-red-300 bg-red-50 p-3 text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">{{ problem }}</p>
```

- [ ] **Langkah 4: Halaman Pengaturan**

**`resources/js/Components/ConnectWizard.vue`** (ubah)

```diff
diff --git a/resources/js/Components/ConnectWizard.vue b/resources/js/Components/ConnectWizard.vue
index 1be20da..bb4e704 100644
--- a/resources/js/Components/ConnectWizard.vue
+++ b/resources/js/Components/ConnectWizard.vue
@@ -2,7 +2,7 @@
 import { Link, router } from '@inertiajs/vue3';
 import { computed, nextTick, onMounted, ref, useId, useTemplateRef } from 'vue';
 import { post } from '../lib/http';
-import ClaudeSignIn from './ClaudeSignIn.vue';
+import AccountSignIn from './AccountSignIn.vue';
 
 const props = defineProps({
     guide: { type: Object, required: true },
@@ -114,9 +114,9 @@ onMounted(() => dialog.value.showModal());
                 </h2>
             </header>
 
-            <ClaudeSignIn v-if="step === 'account'" action="Pakai langganan ini" :is-working="isWorking" @ready="connect" @cancel="dialog.close()">
+            <AccountSignIn v-if="step === 'account'" :driver="guide.driver" action="Pakai langganan ini" :is-working="isWorking" @ready="connect" @cancel="dialog.close()">
                 <button v-if="keyGuide" type="button" class="mr-auto underline" :disabled="isWorking" @click="useApiKey">Pakai API key saja</button>
-            </ClaudeSignIn>
+            </AccountSignIn>
 
             <div v-else-if="step === 'key'" class="space-y-4 text-sm">
                 <p>Buka {{ guide.keyPage }}, masuk dengan akun Anda, lalu buat API key baru dan salin.</p>
```

**`resources/js/Components/ProviderCard.vue`** (ubah)

```diff
diff --git a/resources/js/Components/ProviderCard.vue b/resources/js/Components/ProviderCard.vue
index 49cc829..dff7c85 100644
--- a/resources/js/Components/ProviderCard.vue
+++ b/resources/js/Components/ProviderCard.vue
@@ -1,8 +1,10 @@
 <script setup>
 import { router, useForm } from '@inertiajs/vue3';
-import { computed, ref } from 'vue';
+import { computed, onMounted, ref } from 'vue';
+import { ACCOUNTS, describeUsage } from '../lib/connect';
+import { get } from '../lib/http';
 import { matches } from '../lib/search';
-import ClaudeSignIn from './ClaudeSignIn.vue';
+import AccountSignIn from './AccountSignIn.vue';
 import LoadingModal from './LoadingModal.vue';
 import ProviderForm from './ProviderForm.vue';
 
@@ -20,6 +22,7 @@ const isDeleting = ref(false);
 const isSigningIn = ref(false);
 const working = ref('');
 const search = ref('');
+const usage = ref('');
 
 const driver = computed(() => props.drivers.find(({ value }) => value === props.provider.driver));
 const models = computed(() => props.provider.models.filter(({ model }) => matches(search.value, model)));
@@ -43,6 +46,20 @@ function addModel() {
     manual.post(`${url}/models`, { ...withModal, onSuccess: () => manual.reset() });
 }
 
+onMounted(async () => {
+    if (!ACCOUNTS[props.provider.driver]?.reportsUsage) {
+        return;
+    }
+
+    usage.value = 'Memeriksa sisa jatah…';
+
+    try {
+        usage.value = describeUsage((await get(`/settings/accounts/${props.provider.driver}/usage`)).usage);
+    } catch (error) {
+        usage.value = error.message;
+    }
+});
+
 /** Isi modal selama model sedang ditambahkan, atau null kalau tidak ada yang berjalan. */
 const loading = computed(() => {
     if (working.value === 'fetch-models') {
@@ -67,6 +84,7 @@ const loading = computed(() => {
                 <p class="truncate text-sm text-stone-500">
                     {{ provider.is_active ? '' : 'Nonaktif · ' }}{{ provider.is_local ? 'Di PC ini · ' : '' }}{{ provider.url ?? driver.label }}
                 </p>
+                <p v-if="usage" class="text-sm text-stone-500" role="status">{{ usage }}</p>
             </div>
             <button type="button" class="button" :disabled="working !== ''" @click="contact('test')">{{ working === 'test' ? 'Menguji…' : 'Tes koneksi' }}</button>
             <button type="button" class="button" :disabled="working === 'test'" @click="contact('fetch-models')">Ambil daftar model</button>
@@ -79,7 +97,7 @@ const loading = computed(() => {
             <button v-else type="button" class="button" @click="isDeleting = true">Hapus</button>
         </div>
 
-        <ClaudeSignIn v-if="isSigningIn" action="Selesai" @ready="isSigningIn = false" @cancel="isSigningIn = false" />
+        <AccountSignIn v-if="isSigningIn" :driver="provider.driver" action="Selesai" @ready="isSigningIn = false" @cancel="isSigningIn = false" />
 
         <input v-if="provider.models.length > 10" v-model="search" type="search" class="field" placeholder="Cari model…" aria-label="Cari model" />
 
```

**`resources/js/Pages/Settings.vue`** (ubah)

```diff
diff --git a/resources/js/Pages/Settings.vue b/resources/js/Pages/Settings.vue
index 60ef517..5375638 100644
--- a/resources/js/Pages/Settings.vue
+++ b/resources/js/Pages/Settings.vue
@@ -5,7 +5,7 @@ import ComputerAccess from '../Components/ComputerAccess.vue';
 import ConnectWizard from '../Components/ConnectWizard.vue';
 import ProviderCard from '../Components/ProviderCard.vue';
 import ProviderForm from '../Components/ProviderForm.vue';
-import { availableGuides, guideButtons } from '../lib/connect';
+import { availableGuides, guideButtons, keyGuideFor } from '../lib/connect';
 
 const props = defineProps({
     providers: { type: Array, required: true },
@@ -49,7 +49,7 @@ const guides = computed(() => availableGuides(props.providers));
         <ConnectWizard
             v-if="connecting"
             :guide="connecting"
-            :key-guide="connecting.driver === 'claude-subscription' ? guides.find(({ driver }) => driver === 'anthropic') : null"
+            :key-guide="keyGuideFor(connecting, guides)"
             @close="connecting = null"
         />
 
```

- [ ] **Langkah 5: Jalankan tes dan build**

```powershell
php artisan test --compact
npm test
npm run build
```

Hasil: 478 tes PHP lulus, 86 tes JavaScript lulus, dan build berhasil.

- [ ] **Langkah 6: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --no-merges --format=%an)" -c user.email="$(git log -1 --no-merges --format=%ae)" commit -m "feat: panduan memakai langganan Gemini dan sisa jatahnya" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 5: Uji langsung dan kriteria selesai

**Files:**
- Modify: hanya kalau uji ini menemukan cacat. Setiap perbaikan diawali tes yang gagal.

**Interfaces:**
- Consumes: seluruh aplikasi.
- Produces: bukti untuk tujuh kriteria berhasil di spesifikasi.

Langkah 2 dan 3 memakai database terpisah, port terpisah, dan pesan tiruan. Keduanya dijalankan sekali dengan model Helium low, dan memakai sekitar 5% jatah Gemini. Matikan hanya program yang dinyalakan untuk uji ini.

- [ ] **Langkah 1: Semua tes otomatis (kriteria 7)**

```powershell
php artisan test --compact
npm test
vendor\bin\pint --format agent
npm run build
git status --short
```

Hasil: 478 tes PHP lulus, 86 tes JavaScript lulus, Pint tidak mengubah apa pun, build berhasil, dan `git status` hanya menampilkan `tmp/`.

- [ ] **Langkah 2: Alur lengkap dengan Antigravity asli (kriteria 1, 3, 5, dan 6)**

Hubungkan lewat panduan, tekan **Coba**, dan pastikan sisa jatah tampil di Pengaturan. Lalu di obrolan: simpan satu ingatan tiruan, baca satu file tiruan, kirim satu gambar tiruan, ajukan satu rencana file yang dibatalkan, pakai satu jurus tiruan, jalankan `Get-Date` dengan persetujuan, dan tekan **Stop** di tengah jawaban panjang. Setelah itu tidak ada proses `agy.exe` milik aplikasi, tidak ada `sesi-*` dan `jawaban-*` di `%LOCALAPPDATA%\Chatbot\antigravity`, dan jumlah folder di `~/.gemini/antigravity-cli/brain` sama seperti sebelum uji. Email dan token tidak ada di database, halaman, maupun log.

- [ ] **Langkah 3: Berganti model dan pembatasan (kriteria 2 dan 4)**

Di satu percakapan, bergantian memakai model lokal dan Gemini. Jawaban dari folder rahasia tidak terbawa ke Gemini. Minta Gemini membaca file di luar folder yang terdaftar, membuat file tanpa persetujuan, dan membuka web. Tidak ada yang terjadi di luar alat aplikasi. Kirim satu pesan ke Claude langganan untuk memastikan pemindahan kodenya tidak merusaknya.

- [ ] **Langkah 4: Aplikasi pengguna**

Buka `http://localhost:8000` dan `http://localhost:8000/settings`. Keduanya terbuka, **Hubungkan Gemini** membuka langkah langganan, percakapan lama masih ada, dan `storage/logs/laravel.log` tidak punya kesalahan baru. Jangan menyimpan apa pun di sini.

- [ ] **Langkah 5: Laporkan, lalu minta pengguna menghubungkan langganannya**

Tulis hasil setiap kriteria apa adanya. Minta pengguna menghubungkan Gemini sendiri di halaman Pengaturan. Setelah itu pakai superpowers:finishing-a-development-branch untuk menentukan cara menggabungkan cabang `tahap-8-gemini-langganan`.

- [ ] **Langkah 6: Login dari aplikasi, hanya kalau pengguna mau**

Tombol **Login** baru terbukti kalau Antigravity sedang tidak login. Tanyakan dulu ke pengguna, karena mengeluarkan akunnya juga berlaku untuk Antigravity di luar aplikasi ini. Kalau tidak mau, tulis di laporan bahwa bagian ini belum diuji.
