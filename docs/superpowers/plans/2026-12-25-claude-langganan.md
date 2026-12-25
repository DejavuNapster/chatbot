# Claude Langganan (Tahap 7) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Pengguna bisa mengobrol dengan Claude memakai langganan Claude Pro-nya, tanpa API key, dengan ingatan, file, perintah, dan jurus yang bekerja seperti di model online lain.

**Architecture:** Setiap giliran menjalankan `claude -p` sebagai proses anak, tanpa alat bawaan, pengaturan pribadi, atau sesi tersimpan. `ClaudeProcess` berbicara dengannya lewat JSON per baris, dan alat aplikasi dijalankan di proses PHP yang sama. `ClaudeAnswer` menghasilkan kejadian yang sama dengan SDK, jadi `SendMessage` dan tampilan obrolannya hampir tidak berubah.

**Tech Stack:** Laravel 13, PHP 8.4, `laravel/ai` 1.7, Claude Code 2.1 yang dipasang pengguna, SQLite, Inertia 3, Vue 3.5, Tailwind CSS 4, PHPUnit 12, Vitest 5. Tidak ada paket baru.

**Spesifikasi:** `docs/superpowers/specs/2026-12-25-claude-langganan-design.md`

## Global Constraints

- PHP 8.4, Laravel 13, SQLite, PHPUnit (bukan Pest). Frontend memakai JavaScript biasa, bukan TypeScript.
- Jangan menambah paket, tabel, atau kolom baru. Satu folder baru, `app/Claude`, sudah disetujui lewat spesifikasi.
- `php` dan `composer` hanya tersedia di PowerShell, tidak di Git Bash. Semua perintah dijalankan dari `D:\HERD\chatbot`.
- Aplikasi pengguna berjalan dari folder yang sama di `http://localhost:8000`. Jendela servernya tidak dimatikan.
- Folder `tmp` berisi tangkapan layar pengguna. Jangan di-commit.
- Semua teks untuk pengguna berbahasa Indonesia.
- Token login Claude Code tidak pernah dibaca, disimpan, dicatat, atau diteruskan. Login selalu lewat program dan halaman Anthropic.
- `--dangerously-skip-permissions` tidak pernah dipakai. Hanya alat `mcp__chatbot__*` yang boleh ada, dan daftarnya diperiksa di setiap giliran.
- Pengaturan Claude Code milik pengguna tidak dimuat dan tidak diubah.
- Kegagalan tidak pernah memindahkan obrolan ke model lain atau ke API key.
- Provider langganan selalu model online, hanya satu, dan hanya bisa dibuat lewat panduan.
- Tes otomatis memakai `tests/Fixtures/claude-tiruan.php`, tidak pernah akun pengguna.
- Setiap komponen Vue punya satu elemen akar.
- Setelah mengubah PHP, jalankan `vendor\bin\pint --dirty --format agent`.

Blok bertanda **(baru)** adalah isi lengkap berkas. Blok bertanda **(ubah)** adalah `diff` yang bisa diterapkan dengan `git apply`.

## Hal yang sudah diuji di prototipe

Seluruh kode di rencana ini sudah dijalankan di salinan sementara. Jumlah tes yang tertulis berasal dari pengulangan tugas demi tugas. Uji di browser memakai database terpisah, `php-cgi` dan nginx seperti `jalankan.bat`, Claude Code asli, langganan pengguna, dan pesan tiruan.

| Yang diuji dengan Claude Code asli | Hasil |
|---|---|
| Panduan **Hubungkan Claude** saat sudah login | Paket Claude Pro tampil tanpa email, dan empat model muncul dalam sekitar 0,6 detik |
| **Coba** dengan Haiku | Menjawab |
| Pencarian percakapan lama | Alatnya dipakai dan sumbernya tampil di bawah jawaban |
| Perintah `Get-Date` | Menunggu **Jalankan**, lalu **Kirim hasil**, lalu jawabannya dilanjutkan di proses baru |
| **Stop** di tengah jawaban | Berhenti, dan tidak ada proses `claude.exe` yang tertinggal |
| Setelah semua uji | Folder kerja kosong, dan tidak ada sesi tersimpan di Claude Code |

Temuan yang membentuk kode, jangan dihapus walaupun terlihat berlebihan:

- **Petunjuk lewat file.** Di Windows, perintah dijalankan lewat `cmd.exe` yang membatasi panjangnya sekitar 8.000 huruf. Ingatan juga tidak boleh terlihat di daftar proses.
- **`Waiting` setiap detik.** Tanpa itu, nginx memutus aliran yang diam 60 detik, dan **Stop** baru berlaku saat Claude mengirim sesuatu.
- **`opening()` menolak akun tanpa `subscriptionType`.** Claude Code yang login dengan akun API akan menagih kredit.
- **Keterangan tentang alat yang membaca di `ClaudePrompt`.** Riwayat tidak memuat pencarian lama. Tanpa keterangan itu, Claude meralat jawabannya sendiri dan mengaku tidak pernah mencari.
- **`running()` dipanggil sebelum `latestOutput()`.** Urutan sebaliknya bisa kehilangan baris terakhir.
- **Dua langkah cadangan di `--max-turns`.** Setelah alatnya habis, Claude masih butuh kesempatan untuk menjawab.

**Batasan yang diketahui:**

- Tombol **Login** belum diuji dengan login sungguhan, karena itu mengubah login Claude Code pengguna. Itu bagian dari tugas 4, bersama pengguna. Kalau login dari aplikasi tidak bisa, jalan cadangannya `claude auth login` di PowerShell.
- Pesan jatah habis disusun dari dokumentasi dan bentuk kejadian yang tercatat. Jatahnya tidak sengaja dihabiskan.
- Selama menunggu login, satu dari empat proses PHP terpakai, paling lama 5 menit.
- Protokol alatnya sama dengan yang dipakai Agent SDK resmi, tetapi bisa berubah di versi Claude Code berikutnya. Kalau berubah, jawabannya gagal dengan pesan, bukan berjalan tanpa batas.

## Struktur File

| File | Tanggung jawab |
|---|---|
| `app/Claude/ClaudeProgram.php` | Mencari program, status dan login, daftar model, dan menyalakan proses dengan batasannya |
| `app/Claude/ClaudeProcess.php` | Mengirim dan membaca JSON per baris, dan mengakhiri proses |
| `app/Claude/ClaudeFailed.php` | Kegagalan beserta pesannya untuk pengguna |
| `app/Claude/ClaudeTools.php` | Alat aplikasi sebagai server alat, termasuk usulan yang menunggu |
| `app/Claude/ClaudePrompt.php` | Riwayat, gambar, dan hasil alat sebagai satu pesan |
| `app/Claude/{ClaudeAnswer,Waiting}.php` | Satu jawaban sebagai aliran kejadian |
| `app/Claude/ClaudeTurn.php` | Menyiapkan giliran baru atau lanjutan dari `ChatAgent` |
| `app/Pc/ChildEnvironment.php` | Membuang isi `.env` dari lingkungan program lain, dipindahkan dari `CommandRunner` |
| `app/Http/Controllers/ClaudeSignInController.php` | Status dan login untuk panduan |
| `resources/js/Components/ClaudeSignIn.vue`, `resources/js/lib/connect.js` | Langkah login dan isi panduan |

---

## Tugas 1: Menghubungkan langganan

**Files:**
- Create: `app/Claude/ClaudeFailed.php`, `app/Claude/ClaudeProcess.php`, `app/Claude/ClaudeProgram.php`, `app/Http/Controllers/ClaudeSignInController.php`, `app/Pc/ChildEnvironment.php`
- Modify: `app/Ai/ErrorTranslator.php`, `app/Ai/ModelCatalog.php`, `app/Ai/ProviderDriver.php`, `app/Http/Controllers/ConnectionController.php`, `app/Http/Controllers/ProviderController.php`, `app/Http/Requests/ConnectionRequest.php`, `app/Http/Requests/ProviderRequest.php`, `app/Pc/CommandRunner.php`, `config/chat.php`, `routes/web.php`
- Test: `tests/Concerns/FakesClaude.php`, `tests/Feature/ClaudeConnectionTest.php`, `tests/Fixtures/claude-tiruan.php`

**Interfaces:**
- Consumes: `ModelCatalog::store()`, `ErrorTranslator::translate()`, dan `POST /settings/connections` dari tahap 6.
- Produces:
  - `ProviderDriver::ClaudeSubscription` (`claude-subscription`) dan `ProviderDriver::usesAccount(): bool`
  - `ClaudeProgram::TOOL_SERVER`, `ClaudeProgram::TOOL_PREFIX`
  - `ClaudeProgram::status(): array` dan `signIn(): array` dengan `installed`, `signed_in`, `other_account`, `plan`
  - `ClaudeProgram::models(): list<string>`
  - `ClaudeProgram::open(string $instructions, ?string $model = null, bool $hasTools = false, int $maxTurns = 1): ClaudeProcess`
  - `ClaudeProcess::initialize(): void`, `opening(?array $message): ?array`, `ask(array $content): void`, `reply(array $request, array|object $result): void`, `messages(int $quietSeconds): Generator`, `errorOutput(): string`, `stop(): void`
  - `ClaudeFailed::unexpectedTools()`, `stopped()`, dan `reported()`, yang dipakai di tugas 2
  - `GET /settings/claude` dan `POST /settings/claude/sign-in`
  - `uses_account` di setiap unsur `drivers` pada halaman Pengaturan
  - Untuk tes: `FakesClaude::fakeClaude(array $script = [])`, `claudeModel()`, `claudeReceived(string $key)`, `claudeQuestions()`, `assertClaudeCleanedUp()`

- [ ] **Langkah 1: Tulis tes yang gagal, beserta Claude tiruannya**

**`tests/Fixtures/claude-tiruan.php`** (baru)

```php
<?php

/*
 * Tiruan Claude Code untuk tes. Bicaranya sama dengan program aslinya, tetapi jawabannya diambil dari naskah.json di folder kerjanya:
 * - status: keluaran "auth status"
 * - statusSesudahLogin: status setelah "auth login" dijalankan
 * - akun, model: isi balasan pembuka
 * - alatTambahan: alat lain yang dilaporkan sudah aktif
 * - giliran: satu daftar langkah untuk setiap proses. Unsur satu langkah: teks, ["alat", nama, isian], atau {"kejadian": pesan mentah},
 *   {"diam": detik}, {"berhenti": kode keluar}
 *
 * Semua yang diterimanya dicatat di catatan.jsonl.
 */

$script = json_decode(file_get_contents('naskah.json'), true);
$arguments = array_slice($argv, 1);

function record(array $entry): void
{
    file_put_contents('catatan.jsonl', json_encode($entry)."\n", FILE_APPEND);
}

function send(array $message): void
{
    fwrite(STDOUT, json_encode($message)."\n");
    fflush(STDOUT);
}

function receive(): array
{
    $line = fgets(STDIN);

    // Aplikasinya menutup percakapan.
    return $line === false ? exit(1) : json_decode($line, true);
}

function ask(string $method, array $params = []): array
{
    static $number = 0;
    $id = 'minta-'.++$number;

    send(['type' => 'control_request', 'request_id' => $id, 'request' => [
        'subtype' => 'mcp_message', 'server_name' => 'chatbot',
        'message' => ['jsonrpc' => '2.0', 'id' => $number, 'method' => $method, 'params' => $params],
    ]]);

    $reply = receive();

    if (($reply['response']['request_id'] ?? null) !== $id || ($reply['response']['response']['mcp_response']['id'] ?? null) !== $number) {
        fwrite(STDERR, 'Balasan tidak cocok: '.json_encode($reply));
        exit(2);
    }

    return $reply['response']['response']['mcp_response']['result'];
}

function stream(array $event): void
{
    send(['type' => 'stream_event', 'event' => $event]);
}

if ($arguments === ['auth', 'status']) {
    record(['perintah' => 'auth status']);
    echo json_encode(is_file('sudah-login') ? $script['statusSesudahLogin'] : $script['status']);
    exit;
}

if (array_slice($arguments, 0, 2) === ['auth', 'login']) {
    record(['perintah' => implode(' ', $arguments)]);
    touch('sudah-login');
    exit;
}

$file = $arguments[array_search('--system-prompt-file', $arguments, true) + 1];
$opening = receive();
$start = ['pid' => getmypid(), 'argumen' => $arguments, 'petunjuk' => file_get_contents($file), 'lingkungan' => array_keys(getenv())];

send(['type' => 'control_response', 'response' => ['subtype' => 'success', 'request_id' => $opening['request_id'], 'response' => [
    'models' => $script['model'], 'account' => $script['akun'],
]]]);

$question = fgets(STDIN);

if ($question === false) {
    record($start);
    exit;
}

record([...$start, 'pesan' => json_decode($question, true)['message']['content'], 'petunjukMasihAda' => is_file($file)]);

$tools = [];

if (in_array('--allowedTools', $arguments, true)) {
    ask('initialize', ['protocolVersion' => '2025-06-18']);
    $list = ask('tools/list')['tools'];
    record(['alat' => $list]);
    $tools = array_map(fn (array $tool): string => 'mcp__chatbot__'.$tool['name'], $list);
}

send(['type' => 'system', 'subtype' => 'init', 'tools' => [...$tools, ...$script['alatTambahan'] ?? []]]);

$turn = is_file('giliran') ? (int) file_get_contents('giliran') : 0;
file_put_contents('giliran', $turn + 1);

foreach ($script['giliran'][$turn] ?? [] as $stepNumber => $step) {
    stream(['type' => 'message_start']);
    $calls = [];

    foreach ((array) $step as $part) {
        if (is_string($part)) {
            stream(['type' => 'content_block_delta', 'delta' => ['type' => 'text_delta', 'text' => $part]]);
        } elseif (isset($part['kejadian'])) {
            send($part['kejadian']);
        } elseif (isset($part['diam'])) {
            usleep((int) ($part['diam'] * 1_000_000));
        } elseif (isset($part['berhenti'])) {
            fwrite(STDERR, 'mati mendadak');
            exit($part['berhenti']);
        } else {
            $id = 'toolu_'.$turn.$stepNumber.count($calls);
            stream(['type' => 'content_block_start', 'content_block' => ['type' => 'tool_use', 'id' => $id, 'name' => 'mcp__chatbot__'.$part[1]]]);
            stream(['type' => 'content_block_delta', 'delta' => ['type' => 'input_json_delta', 'partial_json' => json_encode($part[2])]]);
            $calls[$id] = $part;
        }
    }

    foreach ($calls as $id => [, $name, $input]) {
        $result = ask('tools/call', ['name' => $name, 'arguments' => $input, '_meta' => ['claudecode/toolUseId' => $id]]);
        record(['hasilAlat' => $result['content'][0]['text']]);
    }
}

send(['type' => 'result', 'subtype' => 'success', 'is_error' => false, 'result' => '']);

// Program aslinya baru berakhir setelah aplikasinya menutup percakapan.
fgets(STDIN);
```

**`tests/Concerns/FakesClaude.php`** (baru)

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
 * Mengganti Claude Code dengan program tiruan, supaya tes tidak pernah memakai akun pengguna.
 */
trait FakesClaude
{
    private const SIGNED_IN = ['loggedIn' => true, 'authMethod' => 'claude.ai', 'subscriptionType' => 'pro'];

    private string $claudeFolder;

    /**
     * @param  array<string, mixed>  $script  lihat tests/Fixtures/claude-tiruan.php
     */
    protected function fakeClaude(array $script = []): void
    {
        $this->claudeFolder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'claude-tiruan-'.Str::random(8);
        File::ensureDirectoryExists($this->claudeFolder);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($this->claudeFolder));

        File::put($this->claudeFolder.'/naskah.json', json_encode([
            'status' => self::SIGNED_IN,
            'akun' => ['subscriptionType' => 'Claude Pro'],
            'model' => [['value' => 'default', 'resolvedModel' => 'claude-a'], ['value' => 'opus', 'resolvedModel' => 'claude-a'], ['value' => 'haiku', 'resolvedModel' => 'claude-b']],
            ...$script,
        ]));

        config([
            'chat.claude.command' => [PHP_BINARY, base_path('tests/Fixtures/claude-tiruan.php')],
            'chat.claude.folder' => $this->claudeFolder,
        ]);
    }

    protected function claudeModel(): ProviderModel
    {
        $provider = Provider::factory()->cloud(ProviderDriver::ClaudeSubscription)->create(['api_key' => null]);

        return ProviderModel::factory()->for($provider)->vision()->create(['model' => 'claude-a', 'supports_tools' => true]);
    }

    /**
     * Yang diterima program tiruan, dari yang paling awal.
     *
     * @param  string  $key  hanya catatan yang memuat bagian ini, dan hanya bagian itu
     * @return Collection<int, mixed>
     */
    protected function claudeReceived(string $key): Collection
    {
        $file = $this->claudeFolder.'/catatan.jsonl';

        return collect(is_file($file) ? file($file) : [])
            ->map(fn (string $line): array => json_decode($line, true))
            ->filter(fn (array $entry): bool => array_key_exists($key, $entry))
            ->pluck($key)->values();
    }

    /**
     * Teks pertanyaan yang diterima di setiap proses, dengan blok-bloknya digabung.
     *
     * @return list<string>
     */
    protected function claudeQuestions(): array
    {
        return $this->claudeReceived('pesan')->map(fn (array $content): string => implode("\n---\n", array_column($content, 'text')))->all();
    }

    /** Benar kalau tidak ada proses dan file petunjuk yang tertinggal. */
    protected function assertClaudeCleanedUp(): void
    {
        $this->assertSame([], File::glob($this->claudeFolder.'/petunjuk-*.txt'));

        foreach ($this->claudeReceived('pid') as $pid) {
            exec("tasklist /FI \"PID eq {$pid}\" /NH", $output);
            $this->assertStringNotContainsString(" {$pid} ", implode("\n", $output));
        }
    }
}
```

**`tests/Feature/ClaudeConnectionTest.php`** (baru)

```php
<?php

namespace Tests\Feature;

use App\Ai\ProviderDriver;
use App\Models\Provider;
use App\Models\ProviderModel;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesClaude;
use Tests\TestCase;

class ClaudeConnectionTest extends TestCase
{
    use FakesClaude;

    private const SIGNED_OUT = ['loggedIn' => false, 'authMethod' => 'none'];

    /**
     * @param  array<string, mixed>  $status
     * @param  array<string, mixed>  $expected
     */
    #[DataProvider('statuses')]
    public function test_status_login_dilaporkan_tanpa_data_akun(array $status, array $expected): void
    {
        $this->fakeClaude(['status' => $status]);

        $this->getJson('/settings/claude')->assertOk()->assertExactJson(['installed' => true, ...$expected]);
    }

    /**
     * @return array<string, array{array<string, mixed>, array<string, mixed>}>
     */
    public static function statuses(): array
    {
        return [
            'langganan' => [['loggedIn' => true, 'authMethod' => 'claude.ai', 'subscriptionType' => 'pro', 'email' => 'orang@contoh.test'], ['signed_in' => true, 'other_account' => false, 'plan' => 'pro']],
            'belum login' => [self::SIGNED_OUT, ['signed_in' => false, 'other_account' => false, 'plan' => null]],
            'akun API' => [['loggedIn' => true, 'authMethod' => 'console'], ['signed_in' => false, 'other_account' => true, 'plan' => null]],
        ];
    }

    public function test_program_yang_belum_terpasang_dilaporkan(): void
    {
        config(['chat.claude.command' => []]);

        $this->getJson('/settings/claude')->assertOk()->assertExactJson(['installed' => false, 'signed_in' => false, 'other_account' => false, 'plan' => null]);
        $this->postJson('/settings/claude/sign-in')->assertUnprocessable()->assertJsonPath('message', 'Claude Code tidak ditemukan di PC ini. Hubungkan lagi lewat Pengaturan.');
    }

    public function test_login_dijalankan_oleh_claude_code(): void
    {
        $this->fakeClaude(['status' => self::SIGNED_OUT, 'statusSesudahLogin' => ['loggedIn' => true, 'authMethod' => 'claude.ai', 'subscriptionType' => 'pro']]);

        $this->postJson('/settings/claude/sign-in')->assertOk()->assertJson(['signed_in' => true, 'plan' => 'pro']);

        $this->assertContains('auth login --claudeai', $this->claudeReceived('perintah'));
    }

    public function test_login_yang_tidak_diselesaikan_dijelaskan(): void
    {
        $this->fakeClaude(['status' => self::SIGNED_OUT, 'statusSesudahLogin' => self::SIGNED_OUT]);

        $this->postJson('/settings/claude/sign-in')->assertUnprocessable()
            ->assertJsonPath('message', 'Login belum selesai. Coba lagi, atau jalankan “claude auth login” di PowerShell lalu klik Periksa lagi.');
    }

    public function test_langganan_disimpan_sebagai_penyedia_online_tanpa_key(): void
    {
        $lokal = ProviderModel::factory()->create(['is_default' => true]);
        $this->fakeClaude();

        $response = $this->postJson('/settings/connections', ['driver' => 'claude-subscription', 'api_key' => 'diabaikan'])->assertCreated();

        $this->assertSame(['claude-a', 'claude-b'], array_column($response->json('models'), 'model'));
        $provider = Provider::query()->where('driver', 'claude-subscription')->sole();
        $this->assertSame(['Claude (langganan)', null, null, false], [$provider->name, $provider->api_key, $provider->url, $provider->is_local]);
        $this->assertSame([[true, true], [true, true]], $provider->models->map(fn (ProviderModel $model): array => [$model->supports_images, $model->supports_tools])->all());
        $this->assertTrue($lokal->refresh()->is_default);
        // Tidak ada pertanyaan yang dikirim, jadi jatahnya tidak terpakai.
        $this->assertCount(0, $this->claudeReceived('pesan'));
        $this->assertClaudeCleanedUp();
        Http::assertNothingSent();
    }

    public function test_langganan_bisa_berdampingan_dengan_api_key_tetapi_hanya_satu(): void
    {
        Provider::factory()->cloud(ProviderDriver::Anthropic)->create();
        $this->fakeClaude();

        $this->postJson('/settings/connections', ['driver' => 'claude-subscription'])->assertCreated();

        $this->postJson('/settings/connections', ['driver' => 'claude-subscription'])->assertUnprocessable()->assertJsonPath('message', 'Claude (langganan) sudah ada di Pengaturan.');
    }

    public function test_tanpa_login_tidak_ada_yang_disimpan(): void
    {
        $this->fakeClaude(['akun' => ['tokenSource' => 'none']]);

        $this->postJson('/settings/connections', ['driver' => 'claude-subscription'])->assertUnprocessable()
            ->assertJsonPath('message', 'Claude Code tidak sedang login dengan langganan Claude. Login lagi lewat Pengaturan.');

        $this->assertDatabaseEmpty('providers');
        $this->assertClaudeCleanedUp();
    }

    public function test_penyedia_langganan_tidak_bisa_dibuat_manual_atau_dijadikan_lokal(): void
    {
        $this->post('/settings/providers', ['name' => 'Claude', 'driver' => 'claude-subscription'])->assertSessionHasErrors('driver');
        $lokal = Provider::factory()->create();
        $this->patch("/settings/providers/{$lokal->id}", ['name' => 'Claude', 'driver' => 'claude-subscription', 'url' => 'http://localhost'])->assertSessionHasErrors('driver');
        $provider = $this->claudeModel()->provider;

        $this->patch("/settings/providers/{$provider->id}", ['name' => 'Claude saya', 'is_active' => false, 'is_local' => true, 'driver' => 'openai', 'url' => 'http://localhost', 'api_key' => 'kunci'])
            ->assertSessionHasNoErrors();

        $provider->refresh();
        $this->assertSame(['Claude saya', false, false, ProviderDriver::ClaudeSubscription, null, null], [
            $provider->name, $provider->is_active, $provider->is_local, $provider->driver, $provider->url, $provider->api_key,
        ]);
        $this->get('/settings')->assertInertia(fn (Assert $page) => $page
            ->where('drivers', fn ($drivers): bool => $drivers->where('uses_account', true)->pluck('value')->all() === ['claude-subscription']));
    }
}
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
php artisan test --compact tests/Feature/ClaudeConnectionTest.php
```

Hasil: 10 tes gagal, karena jenis provider dan alamatnya belum ada.

- [ ] **Langkah 3: Jenis provider, pengaturan, dan lingkungan proses**

**`app/Ai/ProviderDriver.php`** (ubah)

```diff
--- a/app/Ai/ProviderDriver.php
+++ b/app/Ai/ProviderDriver.php
@@ -5,6 +5,7 @@
 enum ProviderDriver: string
 {
     case Anthropic = 'anthropic';
+    case ClaudeSubscription = 'claude-subscription';
     case Gemini = 'gemini';
     case OpenAi = 'openai';
     case OpenAiCompatible = 'openai-compatible';
@@ -13,6 +14,7 @@ public function label(): string
     {
         return match ($this) {
             self::Anthropic => 'Claude (Anthropic)',
+            self::ClaudeSubscription => 'Claude langganan, lewat Claude Code',
             self::Gemini => 'Gemini (Google)',
             self::OpenAi => 'OpenAI',
             self::OpenAiCompatible => 'OpenAI-compatible (LM Studio dan lainnya)',
@@ -23,6 +25,7 @@ public function shortName(): string
     {
         return match ($this) {
             self::Anthropic => 'Claude',
+            self::ClaudeSubscription => 'Claude (langganan)',
             self::Gemini => 'Gemini',
             self::OpenAi => 'OpenAI',
             self::OpenAiCompatible => 'OpenAI-compatible',
@@ -35,7 +38,7 @@ public function defaultUrl(): ?string
             self::Anthropic => 'https://api.anthropic.com/v1',
             self::Gemini => 'https://generativelanguage.googleapis.com/v1beta',
             self::OpenAi => 'https://api.openai.com/v1',
-            self::OpenAiCompatible => null,
+            self::OpenAiCompatible, self::ClaudeSubscription => null,
         };
     }
 
@@ -47,13 +50,21 @@ public function billingUrl(): ?string
         return match ($this) {
             self::Anthropic => 'https://platform.claude.com/spending/billing',
             self::Gemini => 'https://aistudio.google.com/billing',
-            self::OpenAi, self::OpenAiCompatible => null,
+            self::OpenAi, self::OpenAiCompatible, self::ClaudeSubscription => null,
         };
     }
 
     public function requiresApiKey(): bool
     {
-        return $this !== self::OpenAiCompatible;
+        return ! in_array($this, [self::OpenAiCompatible, self::ClaudeSubscription], true);
+    }
+
+    /**
+     * Penyedia yang dipakai lewat program resminya dengan akun pengguna, bukan lewat alamat dan API key.
+     */
+    public function usesAccount(): bool
+    {
+        return $this === self::ClaudeSubscription;
     }
 
     public function supportsImagesByDefault(): bool
```

**`config/chat.php`** (ubah)

```diff
--- a/config/chat.php
+++ b/config/chat.php
@@ -56,4 +56,11 @@
         'output_in_history' => 2_000,
     ],
 
+    // Claude Code, untuk memakai langganan Claude. Kalau kosong, programnya dicari dan foldernya ditentukan sendiri.
+    'claude' => [
+        'command' => null,
+        'folder' => null,
+        'login_seconds' => 300,
+    ],
+
 ];
```

**`app/Pc/ChildEnvironment.php`** (baru)

```php
<?php

namespace App\Pc;

use Dotenv\Dotenv;

/**
 * Lingkungan untuk program yang dijalankan aplikasi ini.
 */
class ChildEnvironment
{
    /**
     * Laravel menaruh isi .env di lingkungan prosesnya, termasuk kunci yang membuka API key pengguna.
     *
     * @return array<string, false> salah berarti variabelnya dibuang
     */
    public static function withoutAppSecrets(): array
    {
        $file = app()->environmentFilePath();

        return is_file($file) ? array_fill_keys(array_keys(Dotenv::parse((string) file_get_contents($file))), false) : [];
    }
}
```

**`app/Pc/CommandRunner.php`** (ubah)

```diff
--- a/app/Pc/CommandRunner.php
+++ b/app/Pc/CommandRunner.php
@@ -3,7 +3,6 @@
 namespace App\Pc;
 
 use App\Models\Command;
-use Dotenv\Dotenv;
 use Illuminate\Contracts\Process\InvokedProcess;
 use Illuminate\Support\Facades\Process;
 use Throwable;
@@ -96,25 +95,13 @@ private function execute(Command $command): void
     private function start(Command $command): InvokedProcess
     {
         return Process::path($command->folder)
-            ->env($this->withoutAppSecrets())
+            ->env(ChildEnvironment::withoutAppSecrets())
             // JSON hanya berisi huruf ASCII, jadi tidak ada huruf yang berubah di perjalanan.
             ->input(json_encode(['command' => $command->command], JSON_THROW_ON_ERROR))
             ->forever()
             ->start(PowerShell::script('run-command'));
     }
 
-    /**
-     * Laravel menaruh isi .env di lingkungan prosesnya, termasuk kunci yang membuka API key pengguna.
-     *
-     * @return array<string, false>
-     */
-    private function withoutAppSecrets(): array
-    {
-        $file = app()->environmentFilePath();
-
-        return is_file($file) ? array_fill_keys(array_keys(Dotenv::parse((string) file_get_contents($file))), false) : [];
-    }
-
     /** Hanya satu permintaan yang bisa mengambil perintah ini. */
     private function claim(Command $command): bool
     {
```

- [ ] **Langkah 4: Claude Code sebagai program**

**`app/Claude/ClaudeFailed.php`** (baru)

```php
<?php

namespace App\Claude;

use App\Ai\TranslatedError;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Claude Code tidak bisa menyelesaikan permintaan. Pesan untuk pengguna sudah disiapkan, dan rincian teknisnya untuk log.
 */
class ClaudeFailed extends RuntimeException
{
    private function __construct(public readonly TranslatedError $error, string $detail)
    {
        parent::__construct($detail);
    }

    public static function notInstalled(): self
    {
        return new self(new TranslatedError('Claude Code tidak ditemukan di PC ini. Hubungkan lagi lewat Pengaturan.', needsSettings: true), 'Program claude tidak ditemukan.');
    }

    public static function notSignedIn(string $detail = 'Belum login.'): self
    {
        return new self(new TranslatedError('Claude Code tidak sedang login dengan langganan Claude. Login lagi lewat Pengaturan.', needsSettings: true), $detail);
    }

    public static function signInUnfinished(string $detail): self
    {
        return new self(new TranslatedError('Login belum selesai. Coba lagi, atau jalankan “claude auth login” di PowerShell lalu klik Periksa lagi.'), $detail);
    }

    /**
     * @param  list<string>  $tools
     */
    public static function unexpectedTools(array $tools): self
    {
        return new self(new TranslatedError('Alat Claude Code berbeda dari alat aplikasi ini, jadi jawabannya dihentikan.'), 'Daftar alat: '.implode(', ', $tools));
    }

    public static function stopped(string $detail): self
    {
        return new self(new TranslatedError('Claude Code berhenti sebelum jawabannya selesai. Coba lagi.'), $detail);
    }

    /**
     * @param  ?string  $category  jenis kesalahan menurut Claude Code
     * @param  ?int  $resetsAt  waktu jatahnya pulih, dalam detik Unix
     */
    public static function reported(?string $category, string $detail, string $model, ?int $resetsAt = null): self
    {
        return match (true) {
            in_array($category, ['authentication_failed', 'oauth_org_not_allowed'], true) => self::notSignedIn($detail),
            $category === 'rate_limit' => new self(new TranslatedError('Jatah langganan Claude Anda habis.'.self::resetTime($resetsAt).' Tunggu atau ganti model.'), $detail),
            $category === 'billing_error' => new self(new TranslatedError('Langganan Claude Anda tidak bisa dipakai untuk model ini. Periksa langganannya di claude.ai atau ganti model.'), $detail),
            $category === 'model_not_found' => new self(new TranslatedError("Model {$model} tidak tersedia di langganan Anda. Ambil ulang daftar model di Pengaturan.", needsSettings: true), $detail),
            in_array($category, ['overloaded', 'server_error'], true) => new self(new TranslatedError('Server Claude sedang sibuk. Coba lagi sebentar lagi.'), $detail),
            preg_match('/prompt is too long|context.?(length|window)/i', $detail) === 1 => new self(new TranslatedError("Obrolan ini terlalu panjang untuk model {$model}. Mulai obrolan baru atau pilih model lain."), $detail),
            default => self::stopped($detail),
        };
    }

    private static function resetTime(?int $resetsAt): string
    {
        if ($resetsAt === null) {
            return '';
        }

        $time = Carbon::createFromTimestamp($resetsAt, config('app.timezone'))->locale('id');

        return ' Pulih '.($time->isToday() ? 'hari ini' : $time->isoFormat('dddd, D MMMM')).' pukul '.$time->format('H.i').'.';
    }
}
```

**`app/Claude/ClaudeProcess.php`** (baru)

```php
<?php

namespace App\Claude;

use Generator;
use Illuminate\Contracts\Process\InvokedProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Symfony\Component\Process\InputStream;

/**
 * Percakapan dua arah dengan satu proses Claude Code: satu JSON per baris, seperti Agent SDK resminya.
 */
class ClaudeProcess
{
    private const INITIALIZE = 'initialize';

    private const LOOK_EVERY_MICROSECONDS = 20_000;

    private const WAITING_EVERY_SECONDS = 1.0;

    public function __construct(
        private readonly InvokedProcess $process,
        private readonly InputStream $input,
        private readonly string $instructionsFile,
    ) {}

    public function initialize(): void
    {
        $this->send(['type' => 'control_request', 'request_id' => self::INITIALIZE, 'request' => ['subtype' => 'initialize', 'hooks' => null]]);
    }

    /**
     * Balasan pembuka dari Claude Code, atau kosong kalau pesannya bukan itu. Setelahnya, petunjuk sudah dibaca dan pertanyaan boleh dikirim.
     * Tanpa langganan berarti gagal, supaya akun API yang berbayar tidak terpakai diam-diam.
     *
     * @param  array<string, mixed>|null  $message
     * @return array<string, mixed>|null
     */
    public static function opening(?array $message): ?array
    {
        $response = $message['response'] ?? [];

        if (($message['type'] ?? null) !== 'control_response' || ($response['request_id'] ?? null) !== self::INITIALIZE) {
            return null;
        }

        return match (true) {
            $response['subtype'] !== 'success' => throw ClaudeFailed::stopped((string) ($response['error'] ?? 'Pembukaan ditolak.')),
            blank($response['response']['account']['subscriptionType'] ?? null) => throw ClaudeFailed::notSignedIn(),
            default => $response['response'],
        };
    }

    /**
     * @param  list<array<string, mixed>>  $content
     */
    public function ask(array $content): void
    {
        File::delete($this->instructionsFile);

        $this->send(['type' => 'user', 'message' => ['role' => 'user', 'content' => $content]]);
    }

    /**
     * Jawab permintaan untuk server alat.
     *
     * @param  array<string, mixed>  $request  pesan control_request yang dijawab
     * @param  array<string, mixed>|object  $result
     */
    public function reply(array $request, array|object $result): void
    {
        $id = $request['request']['message']['id'] ?? null;

        $this->send(['type' => 'control_response', 'response' => [
            'subtype' => 'success',
            'request_id' => $request['request_id'],
            'response' => ['mcp_response' => ['jsonrpc' => '2.0', ...$id === null ? [] : ['id' => $id], 'result' => $result]],
        ]]);
    }

    /**
     * Pesan dari Claude Code sampai prosesnya berakhir. Setiap detik tanpa kabar menghasilkan null, supaya pembacanya sempat berhenti.
     *
     * @param  int  $quietSeconds  batas tanpa kabar sebelum dianggap gagal
     * @return Generator<int, array<string, mixed>|null>
     */
    public function messages(int $quietSeconds): Generator
    {
        $buffer = '';
        $heardAt = $toldAt = microtime(true);

        while (true) {
            // Ditanyakan sebelum membaca, supaya baris terakhirnya tidak terlewat.
            $isRunning = $this->process->running();
            $output = $this->process->latestOutput();
            $buffer .= $output;

            while (($end = strpos($buffer, "\n")) !== false) {
                $message = json_decode(substr($buffer, 0, $end), true);
                $buffer = substr($buffer, $end + 1);

                if (is_string($message['type'] ?? null)) {
                    yield $message;
                }

                // Alat yang lama berjalan di antara dua pesan bukan berarti Claude Code diam.
                $heardAt = $toldAt = microtime(true);
            }

            if (! $isRunning) {
                return;
            }

            if ($output !== '') {
                continue;
            }

            if (microtime(true) - $heardAt > $quietSeconds) {
                throw ClaudeFailed::stopped('Tidak ada kabar dari Claude Code sampai batas waktu.');
            }

            if (microtime(true) - $toldAt >= self::WAITING_EVERY_SECONDS) {
                $toldAt = microtime(true);

                yield null;
            }

            usleep(self::LOOK_EVERY_MICROSECONDS);
        }
    }

    public function errorOutput(): string
    {
        return Str::limit(trim($this->process->errorOutput()), 500);
    }

    public function stop(): void
    {
        $this->input->close();
        $this->process->stop(0);

        File::delete($this->instructionsFile);
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function send(array $message): void
    {
        $this->input->write(json_encode($message, JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n");
    }
}
```

**`app/Claude/ClaudeProgram.php`** (baru)

```php
<?php

namespace App\Claude;

use App\Pc\ChildEnvironment;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\InputStream;
use Throwable;

/**
 * Claude Code yang terpasang di PC ini. Login dan tokennya hanya diurus program itu sendiri.
 */
class ClaudeProgram
{
    /** Server alat milik aplikasi ini, dan awalan yang diberikan Claude Code untuk nama alatnya. */
    public const TOOL_SERVER = 'chatbot';

    public const TOOL_PREFIX = 'mcp__'.self::TOOL_SERVER.'__';

    private const QUICK_SECONDS = 20;

    private const OLD_FILE_SECONDS = 3600;

    /**
     * @return array{installed: bool, signed_in: bool, other_account: bool, plan: ?string}
     */
    public function status(): array
    {
        if ($this->command() === null) {
            return ['installed' => false, 'signed_in' => false, 'other_account' => false, 'plan' => null];
        }

        $status = json_decode($this->run(['auth', 'status'], self::QUICK_SECONDS)->output(), true);
        $isLoggedIn = ($status['loggedIn'] ?? false) === true;
        $isSubscription = $isLoggedIn && ($status['authMethod'] ?? null) === 'claude.ai';

        return [
            'installed' => true,
            'signed_in' => $isSubscription,
            'other_account' => $isLoggedIn && ! $isSubscription,
            'plan' => $isSubscription && is_string($status['subscriptionType'] ?? null) ? $status['subscriptionType'] : null,
        ];
    }

    /**
     * Claude Code membuka halaman Anthropic di browser, dan baru kembali setelah pengguna selesai login.
     *
     * @return array{installed: bool, signed_in: bool, other_account: bool, plan: ?string}
     */
    public function signIn(): array
    {
        try {
            $exitCode = $this->run(['auth', 'login', '--claudeai'], (int) config('chat.claude.login_seconds'))->exitCode();
        } catch (ProcessTimedOutException) {
            throw ClaudeFailed::signInUnfinished('Waktu login habis.');
        }

        $status = $this->status();

        // Keluaran programnya bisa memuat alamat login, jadi tidak ikut dicatat.
        return $status['signed_in'] ? $status : throw ClaudeFailed::signInUnfinished("Program login berakhir dengan kode {$exitCode}.");
    }

    /**
     * Model untuk akun ini, menurut Claude Code. Tidak memakai jatah.
     *
     * @return list<string>
     */
    public function models(): array
    {
        $process = $this->open('Jawab sesingkat mungkin.');

        try {
            $process->initialize();

            foreach ($process->messages(self::QUICK_SECONDS) as $message) {
                if ($opening = ClaudeProcess::opening($message)) {
                    return collect($opening['models'] ?? [])
                        ->map(fn (array $model): ?string => $model['resolvedModel'] ?? $model['value'] ?? null)
                        ->filter()->unique()->values()->all();
                }
            }
        } finally {
            $process->stop();
        }

        throw ClaudeFailed::stopped('Daftar model tidak diterima.');
    }

    /**
     * Nyalakan Claude Code tanpa alat bawaan, tanpa pengaturan pribadi pengguna, dan tanpa menyimpan percakapannya.
     *
     * @param  bool  $hasTools  benar kalau alat dari aplikasi ini ikut ditawarkan
     */
    public function open(string $instructions, ?string $model = null, bool $hasTools = false, int $maxTurns = 1): ClaudeProcess
    {
        $command = $this->command() ?? throw ClaudeFailed::notInstalled();
        // Ditulis ke file, karena baris perintah Windows pendek dan terlihat di daftar proses.
        $file = $this->folder().DIRECTORY_SEPARATOR.'petunjuk-'.Str::uuid().'.txt';
        $input = new InputStream;

        File::put($file, $instructions);

        try {
            $process = $this->process()->input($input)->forever()->start([
                ...$command,
                '-p', '--input-format', 'stream-json', '--output-format', 'stream-json', '--verbose', '--include-partial-messages',
                '--no-session-persistence', '--restricted', '--tools=', '--setting-sources=', '--disable-slash-commands', '--no-chrome',
                '--strict-mcp-config', '--mcp-config', json_encode(['mcpServers' => $hasTools ? [self::TOOL_SERVER => ['type' => 'sdk', 'name' => self::TOOL_SERVER]] : (object) []]),
                '--permission-mode', 'dontAsk', ...$hasTools ? ['--allowedTools', self::TOOL_PREFIX.'*'] : [],
                '--max-turns', (string) $maxTurns,
                '--system-prompt-file', $file,
                ...$model === null ? [] : ['--model', $model],
            ]);
        } catch (Throwable $exception) {
            File::delete($file);

            throw $exception;
        }

        return new ClaudeProcess($process, $input, $file);
    }

    /**
     * @return list<string>|null
     */
    private function command(): ?array
    {
        if (is_array($command = config('chat.claude.command'))) {
            return $command === [] ? null : $command;
        }

        $installed = getenv('USERPROFILE').'\\.local\\bin\\claude.exe';
        $program = is_file($installed) ? $installed : (new ExecutableFinder)->find('claude');

        return $program === null ? null : [$program];
    }

    /**
     * @param  list<string>  $arguments
     */
    private function run(array $arguments, int $seconds): ProcessResult
    {
        return $this->process()->timeout($seconds)->run([...$this->command() ?? throw ClaudeFailed::notInstalled(), ...$arguments]);
    }

    private function process(): PendingProcess
    {
        return Process::path($this->folder())->env([
            ...ChildEnvironment::withoutAppSecrets(),
            // Variabel dari program lain bisa mengganti langganan dengan API key berbayar.
            ...array_fill_keys(preg_grep('/^(ANTHROPIC|CLAUDE)/i', array_keys(getenv())), false),
            'CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC' => '1',
            'CLAUDE_CODE_MAX_RETRIES' => '3',
        ]);
    }

    /** Di luar proyek, karena Claude Code menyertakan keterangan git dari folder kerjanya. */
    private function folder(): string
    {
        $folder = config('chat.claude.folder') ?? getenv('LOCALAPPDATA').'\\Chatbot\\claude';
        File::ensureDirectoryExists($folder);

        // Tertinggal kalau aplikasi atau PC mati di tengah jawaban.
        foreach (File::glob($folder.'/petunjuk-*.txt') as $file) {
            if (time() - (int) @filemtime($file) > self::OLD_FILE_SECONDS) {
                File::delete($file);
            }
        }

        return $folder;
    }
}
```

**`app/Ai/ErrorTranslator.php`** (ubah)

```diff
--- a/app/Ai/ErrorTranslator.php
+++ b/app/Ai/ErrorTranslator.php
@@ -2,6 +2,7 @@
 
 namespace App\Ai;
 
+use App\Claude\ClaudeFailed;
 use App\Models\Provider;
 use Illuminate\Http\Client\ConnectionException;
 use Illuminate\Http\Client\RequestException;
@@ -34,6 +35,8 @@ public function translate(Throwable $exception, Provider $provider, ?string $mod
         $streamError = $exception instanceof StreamErrorException ? (string) $exception->error?->type : '';
 
         return match (true) {
+            $exception instanceof ClaudeFailed => $exception->error,
+
             $exception instanceof InvalidApiKeyException,
             $status === 401,
             preg_match(self::INVALID_KEY, $detail) === 1 => new TranslatedError(
```

**`app/Ai/ModelCatalog.php`** (ubah)

```diff
--- a/app/Ai/ModelCatalog.php
+++ b/app/Ai/ModelCatalog.php
@@ -2,6 +2,7 @@
 
 namespace App\Ai;
 
+use App\Claude\ClaudeProgram;
 use App\Models\Provider;
 use App\Models\ProviderModel;
 use Illuminate\Http\Client\PendingRequest;
@@ -13,6 +14,8 @@ class ModelCatalog
     /** Model yang jelas bukan model obrolan. Tetap disimpan, tetapi tidak langsung diaktifkan. */
     private const NOT_CHAT = '/embed|whisper|tts|transcribe|dall-e|image|imagen|veo|sora|audio|realtime|moderation|rerank/i';
 
+    public function __construct(private readonly ClaudeProgram $claude) {}
+
     /**
      * Ambil daftar model langsung dari penyedia. Kemampuan yang tidak disebutkan penyedia bernilai null.
      *
@@ -22,6 +25,7 @@ public function fetch(Provider $provider): array
     {
         return match ($provider->driver) {
             ProviderDriver::Anthropic => $this->anthropic($provider),
+            ProviderDriver::ClaudeSubscription => $this->claudeSubscription(),
             ProviderDriver::Gemini => $this->gemini($provider),
             ProviderDriver::OpenAi, ProviderDriver::OpenAiCompatible => $this->openAi($provider),
         };
@@ -161,6 +165,16 @@ private function gemini(Provider $provider): array
             ->values()->all();
     }
 
+    /**
+     * Semua model di langganan Claude bisa membaca gambar dan memakai alat.
+     *
+     * @return list<array{model: string, supports_images: true, supports_tools: true}>
+     */
+    private function claudeSubscription(): array
+    {
+        return array_map(fn (string $model): array => ['model' => $model, 'supports_images' => true, 'supports_tools' => true], $this->claude->models());
+    }
+
     private function request(Provider $provider): PendingRequest
     {
         return Http::baseUrl($provider->baseUrl())->acceptJson()->connectTimeout(5)->timeout(20)->throw();
```

- [ ] **Langkah 5: Login, menyambungkan, dan pembatasan formulir**

**`app/Http/Controllers/ClaudeSignInController.php`** (baru)

```php
<?php

namespace App\Http\Controllers;

use App\Claude\ClaudeFailed;
use App\Claude\ClaudeProgram;
use Illuminate\Http\JsonResponse;

class ClaudeSignInController extends Controller
{
    public function __construct(private readonly ClaudeProgram $claude) {}

    public function show(): JsonResponse
    {
        return response()->json($this->claude->status());
    }

    /**
     * Mulai login di Claude Code, lalu tunggu sampai pengguna menyelesaikannya di browser.
     */
    public function store(): JsonResponse
    {
        $this->finishEvenIfClosed();

        try {
            return response()->json($this->claude->signIn());
        } catch (ClaudeFailed $exception) {
            return response()->json(['message' => $exception->error->message], 422);
        }
    }
}
```

**`app/Http/Controllers/ConnectionController.php`** (ubah)

```diff
--- a/app/Http/Controllers/ConnectionController.php
+++ b/app/Http/Controllers/ConnectionController.php
@@ -23,7 +23,7 @@ public function __construct(
     ) {}
 
     /**
-     * Sambungkan penyedia. Key-nya diperiksa dulu, jadi key yang ditolak tidak pernah tersimpan.
+     * Sambungkan penyedia. Key atau login-nya diperiksa dulu, jadi yang ditolak tidak pernah tersimpan.
      */
     public function store(ConnectionRequest $request): JsonResponse
     {
@@ -31,7 +31,7 @@ public function store(ConnectionRequest $request): JsonResponse
         $provider = new Provider([
             'name' => $driver->shortName(),
             'driver' => $driver,
-            'api_key' => $request->validated('api_key'),
+            'api_key' => $request->validated('api_key'), // kosong untuk langganan
             'is_active' => true,
             'is_local' => false,
         ]);
@@ -44,7 +44,7 @@ public function store(ConnectionRequest $request): JsonResponse
 
         if ($available === []) {
             return response()->json([
-                'message' => "Key-nya diterima, tetapi {$provider->name} tidak memberikan model obrolan untuk akun ini.",
+                'message' => ($driver->usesAccount() ? 'Login' : 'Key')."-nya diterima, tetapi {$provider->name} tidak memberikan model obrolan untuk akun ini.",
                 'help_url' => $provider->billingUrl(),
             ], 422);
         }
```

**`app/Http/Controllers/ProviderController.php`** (ubah)

```diff
--- a/app/Http/Controllers/ProviderController.php
+++ b/app/Http/Controllers/ProviderController.php
@@ -46,6 +46,7 @@ public function index(): Response
                 'label' => $driver->label(),
                 'default_url' => $driver->defaultUrl(),
                 'requires_api_key' => $driver->requiresApiKey(),
+                'uses_account' => $driver->usesAccount(),
             ], ProviderDriver::cases()),
             'folders' => Folder::query()->orderBy('name')->get()->map(fn (Folder $folder): array => [
                 ...$folder->only(['id', 'name', 'path', 'can_write', 'local_only']),
```

**`app/Http/Requests/ConnectionRequest.php`** (ubah)

```diff
--- a/app/Http/Requests/ConnectionRequest.php
+++ b/app/Http/Requests/ConnectionRequest.php
@@ -19,15 +19,17 @@ public function rules(): array
             'driver' => [
                 'bail',
                 'required',
-                Rule::enum(ProviderDriver::class)->only([ProviderDriver::Gemini, ProviderDriver::Anthropic]),
+                Rule::enum(ProviderDriver::class)->only([ProviderDriver::Gemini, ProviderDriver::Anthropic, ProviderDriver::ClaudeSubscription]),
                 function (string $attribute, string $value, Closure $fail): void {
-                    if (Provider::query()->where('driver', $value)->exists()) {
-                        $fail(ProviderDriver::from($value)->shortName().' sudah ada di Pengaturan. Ganti key-nya lewat tombol Ubah.');
+                    $driver = ProviderDriver::from($value);
+
+                    if (Provider::query()->where('driver', $driver)->exists()) {
+                        $fail($driver->shortName().' sudah ada di Pengaturan.'.($driver->usesAccount() ? '' : ' Ganti key-nya lewat tombol Ubah.'));
                     }
                 },
             ],
             // Baris baru di dalam key akan menambah header lain ke permintaannya.
-            'api_key' => ['bail', 'required', 'string', 'max:1000', 'regex:/^[\x21-\x7E]+$/D'],
+            'api_key' => [Rule::excludeIf($this->enum('driver', ProviderDriver::class)?->usesAccount() ?? false), 'bail', 'required', 'string', 'max:1000', 'regex:/^[\x21-\x7E]+$/D'],
         ];
     }
 
```

**`app/Http/Requests/ProviderRequest.php`** (ubah)

```diff
--- a/app/Http/Requests/ProviderRequest.php
+++ b/app/Http/Requests/ProviderRequest.php
@@ -14,12 +14,17 @@ class ProviderRequest extends FormRequest
      */
     public function rules(): array
     {
+        // Alamat, key, dan tempat berjalannya ditentukan program resminya.
+        if ($this->isForAccount()) {
+            return ['name' => ['required', 'string', 'max:100'], 'is_active' => ['boolean']];
+        }
+
         $driver = ProviderDriver::tryFrom($this->string('driver')->toString());
         $hasStoredKey = filled($this->route('provider')?->api_key);
 
         return [
             'name' => ['required', 'string', 'max:100'],
-            'driver' => ['required', Rule::enum(ProviderDriver::class)],
+            'driver' => ['required', Rule::enum(ProviderDriver::class)->except(ProviderDriver::ClaudeSubscription)],
             'url' => [Rule::requiredIf($driver === ProviderDriver::OpenAiCompatible), 'nullable', 'url:http,https', 'max:255'],
             'api_key' => [Rule::requiredIf(($driver?->requiresApiKey() ?? false) && ! $hasStoredKey), 'nullable', 'string', 'max:1000'],
             'is_active' => ['boolean'],
@@ -50,6 +55,10 @@ public function details(): array
     {
         $details = $this->validated();
 
+        if ($this->isForAccount()) {
+            return $details;
+        }
+
         if (blank($details['api_key'] ?? null)) {
             unset($details['api_key']);
         }
@@ -58,4 +67,9 @@ public function details(): array
 
         return $details;
     }
+
+    private function isForAccount(): bool
+    {
+        return $this->route('provider')?->driver->usesAccount() ?? false;
+    }
 }
```

**`routes/web.php`** (ubah)

```diff
--- a/routes/web.php
+++ b/routes/web.php
@@ -1,6 +1,7 @@
 <?php
 
 use App\Http\Controllers\ChatController;
+use App\Http\Controllers\ClaudeSignInController;
 use App\Http\Controllers\CommandAccessController;
 use App\Http\Controllers\CommandController;
 use App\Http\Controllers\ConnectionController;
@@ -56,6 +57,8 @@
 
 Route::prefix('settings')->group(function () {
     Route::get('/', [ProviderController::class, 'index'])->name('settings');
+    Route::get('/claude', [ClaudeSignInController::class, 'show'])->name('claude.show');
+    Route::post('/claude/sign-in', [ClaudeSignInController::class, 'store'])->name('claude.sign-in');
     Route::post('/connections', [ConnectionController::class, 'store'])->name('connections.store');
     Route::post('/models/{model}/try', [ConnectionController::class, 'try'])->name('models.try');
     Route::post('/providers', [ProviderController::class, 'store'])->name('providers.store');
```

- [ ] **Langkah 6: Jalankan tes**

```powershell
vendor\bin\pint --dirty --format agent
php artisan test --compact
```

Hasil: 412 tes lulus.

- [ ] **Langkah 7: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --no-merges --format=%an)" -c user.email="$(git log -1 --no-merges --format=%ae)" commit -m "feat: menghubungkan langganan Claude lewat Claude Code" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 2: Mengobrol lewat Claude Code

**Files:**
- Create: `app/Claude/ClaudeAnswer.php`, `app/Claude/ClaudePrompt.php`, `app/Claude/ClaudeTools.php`, `app/Claude/ClaudeTurn.php`, `app/Claude/Waiting.php`
- Modify: `app/Ai/ChatAgent.php`, `app/Ai/ModelProbe.php`, `app/Ai/PrepareMessagesForModel.php`, `app/Chat/SendMessage.php`, `app/Chat/TurnRecorder.php`
- Test: `tests/Feature/ClaudeConnectionTest.php`, `tests/Feature/ClaudeTurnTest.php`

**Interfaces:**
- Consumes: semua yang dihasilkan tugas 1, `ChatAgent::tools()`, `PrepareMessagesForModel::prepare()`, dan `Proposals::canResume()`.
- Produces:
  - `ClaudeTools::match(array $reported): bool`, `answer(array $message): array|object`, `call(string $name, array $arguments, string $callId): ?string`, `report(string $name, array $arguments, string $callId): string`
  - `ClaudePrompt::content(array $messages, bool $isResuming = false): array`
  - `ClaudeAnswer` (bisa diulang dengan `foreach`), `isPaused(): bool`, `steps(): array`
  - `ClaudeTurn::start(ClaudeProgram $program, PendingTurn $turn, ChatAgent $agent): self` dengan `$answer` dan `steps(): array`
  - `ChatAgent::MAX_STEPS` dan `ChatAgent::preparedMessages(?UserMessage $question): array`
  - `TurnRecorder::recordAnswered(PendingTurn $turn, string $text, array $steps, bool $isPaused, TurnContext $context): void`

- [ ] **Langkah 1: Tulis tes yang gagal**

**`tests/Feature/ClaudeTurnTest.php`** (baru)

```php
<?php

namespace Tests\Feature;

use App\Chat\SendMessage;
use App\Models\Command;
use App\Models\Upload;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Enums\MessageStatus;
use Laravel\Ai\Models\ConversationMessage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\FakesClaude;
use Tests\Concerns\MakesCommands;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class ClaudeTurnTest extends TestCase
{
    use FakesClaude;
    use MakesCommands;
    use RunsTurns;

    private const DATE = ['alat', 'jalankan_perintah', ['perintah' => 'Get-Date', 'tujuan' => 'Melihat jam.']];

    private const SEARCH = ['alat', 'cari_percakapan', ['kata_kunci' => 'pompa']];

    public function test_jawaban_mengalir_dan_tersimpan_tanpa_menghubungi_layanan_lain(): void
    {
        $this->fakeClaude(['giliran' => [[['Halo', ' juga']]]]);

        $events = $this->send('Halo "100%" & <b>', model: $this->claudeModel());

        $this->assertSame(['Halo', ' juga'], array_values(array_filter(array_column($events, 'delta'))));
        $this->assertSame('done', last($events)['type']);
        $this->assertSame(['Halo "100%" & <b>'], $this->claudeQuestions());
        $answer = ConversationMessage::query()->where('role', 'assistant')->sole();
        $this->assertSame(['Halo juga', MessageStatus::Completed, 'claude-a'], [$answer->content, $answer->status, $answer->meta['model']]);
        $this->assertSame([false], $this->claudeReceived('petunjukMasihAda')->all());
        $this->assertClaudeCleanedUp();
        Http::assertNothingSent();
    }

    public function test_programnya_dijalankan_tanpa_alat_bawaan_dan_tanpa_rahasia_aplikasi(): void
    {
        $this->fakeClaude(['giliran' => [['Halo']]]);
        putenv('ANTHROPIC_API_KEY=kunci-berbayar');

        try {
            $this->send('Halo', model: $this->claudeModel());
        } finally {
            putenv('ANTHROPIC_API_KEY');
        }

        $arguments = $this->claudeReceived('argumen')->sole();
        foreach (['--tools=', '--restricted', '--setting-sources=', '--strict-mcp-config', '--no-session-persistence', '--disable-slash-commands'] as $flag) {
            $this->assertContains($flag, $arguments);
        }
        $this->assertSame(['dontAsk', 'mcp__chatbot__*', 'claude-a'], array_map(
            fn (string $flag): string => $arguments[array_search($flag, $arguments, true) + 1],
            ['--permission-mode', '--allowedTools', '--model'],
        ));
        $environment = $this->claudeReceived('lingkungan')->sole();
        $this->assertNotContains('ANTHROPIC_API_KEY', $environment);
        $this->assertNotContains('APP_KEY', $environment);
    }

    public function test_alat_berjalan_di_aplikasi_dan_hasilnya_dikirim_kembali(): void
    {
        $this->fakeClaude(['giliran' => [['Pompanya merek Tirtajaya.'], [['Saya cari.', self::SEARCH], 'Mereknya Tirtajaya.']]]);
        $model = $this->claudeModel();
        $this->send('Apa merek pompa saya?', model: $model);

        $events = $this->send('Ingat pompa saya?', model: $model);

        $this->assertStringContainsString('Tirtajaya', $this->claudeReceived('hasilAlat')->sole());
        $this->assertContains('Mencari percakapan lama…', array_column($events, 'activity'));
        $answer = ConversationMessage::query()->where('role', 'assistant')->orderByDesc('id')->first();
        $this->assertSame("Saya cari.\n\nMereknya Tirtajaya.", $answer->content);
        $this->assertSame(['Saya cari.', 'Mereknya Tirtajaya.'], array_column($answer->steps, 'content'));
    }

    public function test_riwayat_ikut_dikirim_dan_jawaban_rahasia_ditahan(): void
    {
        $this->fakeClaude(['giliran' => [['Pertama.'], ['Kedua.']]]);
        $model = $this->claudeModel();
        $percakapan = $this->send('Satu', model: $model)[0]['conversation_id'];
        ConversationMessage::query()->where('role', 'assistant')->sole()->update(['meta' => ['secret' => true]]);

        $this->send('Dua', ['conversation_id' => $percakapan], $model);

        $question = $this->claudeQuestions()[1];
        $this->assertStringContainsString("[Pengguna]\nSatu", $question);
        $this->assertStringContainsString("[Kamu]\n(Jawaban ini memakai data yang hanya boleh dibaca model lokal", $question);
        $this->assertStringNotContainsString('Pertama.', $question);
        $this->assertStringEndsWith("[Pengguna]\nDua", $question);
    }

    public function test_gambar_dan_isi_dokumen_ikut_dikirim(): void
    {
        Storage::fake(Upload::DISK);
        $this->fakeClaude(['giliran' => [['Merah.']]]);
        $uploads = [
            $this->postJson('/uploads', ['file' => UploadedFile::fake()->image('foto.png', 4, 4)])->json('id'),
            $this->postJson('/uploads', ['file' => UploadedFile::fake()->createWithContent('catatan.txt', 'isi catatan')])->json('id'),
        ];

        $this->send('Apa ini?', ['upload_ids' => $uploads], $this->claudeModel());

        $content = $this->claudeReceived('pesan')->sole();
        $this->assertSame(['image', 'text'], array_column($content, 'type'));
        $this->assertSame('image/png', $content[0]['source']['media_type']);
        $this->assertSame(Upload::query()->where('kind', Upload::IMAGE)->sole()->toAttachment()->content(), base64_decode($content[0]['source']['data']));
        $this->assertStringContainsString('isi catatan', $content[1]['text']);
    }

    public function test_perintah_menunggu_persetujuan_lalu_jawabannya_dilanjutkan_di_proses_baru(): void
    {
        $this->fakeClaude(['giliran' => [
            [['Saya periksa.', self::SEARCH], [self::DATE, self::SEARCH], 'Tidak sampai.'],
            ['Sekarang jam sembilan.'],
        ]]);
        $this->fakePowerShell('jam-sembilan');
        $this->allowCommands();
        $percakapan = $this->send('Jam berapa?', model: $this->claudeModel())[0]['conversation_id'];

        $answer = ConversationMessage::query()->where('role', 'assistant')->sole();
        $this->assertSame(['Saya periksa.', MessageStatus::Paused], [$answer->content, $answer->status]);
        $this->assertCount(1, $this->claudeReceived('hasilAlat'));
        $this->assertClaudeCleanedUp();
        $command = Command::query()->sole();
        $this->assertSame([$answer->id, 'Get-Date'], [$command->message_id, $command->command]);

        $this->postJson("/commands/{$command->id}/run")->assertNoContent();
        $this->postJson("/commands/{$command->id}/share", ['share' => true])->assertNoContent();
        $this->events($this->postJson("/c/{$percakapan}/resume"));

        $question = $this->claudeQuestions()[1];
        $this->assertStringContainsString("[Pengguna]\nJam berapa?", $question);
        $this->assertStringContainsString("[Kamu]\nSaya periksa.", $question);
        $this->assertStringContainsString('[Kamu memanggil alat jalankan_perintah]', $question);
        $this->assertStringContainsString('[Hasil alat jalankan_perintah]', $question);
        $this->assertStringContainsString('jam-sembilan', $question);
        $answer->refresh();
        $this->assertSame(["Saya periksa.\n\nSekarang jam sembilan.", MessageStatus::Completed], [$answer->content, $answer->status]);
        $this->assertSame(['cari_percakapan', 'jalankan_perintah'], collect($answer->steps)->pluck('tool_calls')->collapse()->pluck('name')->all());
        $this->get("/c/{$percakapan}")->assertInertia(fn (Assert $page) => $page->where('messages.1.can_resume', false));
    }

    public function test_jawaban_yang_dilanjutkan_bisa_dijeda_lagi(): void
    {
        $this->fakeClaude(['giliran' => [[['Pertama.', self::DATE]], [['Kedua.', self::DATE]], ['Selesai.']]]);
        $this->fakePowerShell('jam-sembilan');
        $this->allowCommands();
        $percakapan = $this->send('Jam berapa?', model: $this->claudeModel())[0]['conversation_id'];

        foreach ([MessageStatus::Paused, MessageStatus::Completed] as $status) {
            $command = Command::query()->orderByDesc('id')->first();
            $this->postJson("/commands/{$command->id}/run")->assertNoContent();
            $this->postJson("/commands/{$command->id}/share", ['share' => false])->assertNoContent();
            $this->events($this->postJson("/c/{$percakapan}/resume"));

            $this->assertSame($status, ConversationMessage::query()->where('role', 'assistant')->sole()->status);
        }

        $this->assertSame("Pertama.\n\nKedua.\n\nSelesai.", ConversationMessage::query()->where('role', 'assistant')->sole()->content);
        $this->assertCount(2, $this->executed());
        // Hasilnya tidak dikirim tanpa izin pengguna.
        $this->assertStringNotContainsString('jam-sembilan', implode("\n", $this->claudeQuestions()));
        $this->assertSame(2, substr_count($this->claudeQuestions()[2], '[Hasil alat jalankan_perintah]'));
    }

    public function test_alat_di_luar_aplikasi_menghentikan_jawaban_sebelum_ada_yang_berjalan(): void
    {
        $this->fakeClaude(['alatTambahan' => ['Bash'], 'giliran' => [[[self::SEARCH], 'Tidak sampai.']]]);

        $events = $this->send('Halo', model: $this->claudeModel());

        $this->assertSame('Alat Claude Code berbeda dari alat aplikasi ini, jadi jawabannya dihentikan.', last($events)['message']);
        $this->assertCount(0, $this->claudeReceived('hasilAlat'));
        $this->assertClaudeCleanedUp();
    }

    public function test_alat_habis_setelah_sepuluh_langkah(): void
    {
        $this->fakeClaude(['giliran' => [[...array_fill(0, 10, [self::SEARCH]), 'Selesai.']]]);

        $this->send('Cari terus', model: $this->claudeModel());

        $results = $this->claudeReceived('hasilAlat');
        $this->assertCount(10, $results);
        $this->assertStringNotContainsString('Alat tidak bisa dipakai lagi', $results[8]);
        $this->assertStringContainsString('Alat tidak bisa dipakai lagi', $results[9]);
        $this->assertSame('12', $this->claudeReceived('argumen')->map(fn (array $arguments): string => $arguments[array_search('--max-turns', $arguments, true) + 1])->sole());
    }

    public function test_model_tanpa_alat_tidak_mendapat_server_alat(): void
    {
        $this->fakeClaude(['giliran' => [['Halo']]]);
        $model = $this->claudeModel();
        $model->update(['supports_tools' => false]);

        $this->assertSame('done', last($this->send('Halo', model: $model))['type']);

        $this->assertNotContains('--allowedTools', $this->claudeReceived('argumen')->sole());
    }

    public function test_stop_berlaku_walaupun_claude_sedang_diam(): void
    {
        $this->fakeClaude(['giliran' => [[['Satu', ['diam' => 30], ' dua']]]]);
        $startedAt = microtime(true);
        $types = [];

        foreach (app(SendMessage::class)->handle($this->pendingTurn('Hitung', $this->claudeModel())) as $event) {
            $types[] = $event['type'];
            $turnId ??= $event['turn_id'];

            if ($event['type'] === 'progress') {
                $this->post("/turns/{$turnId}/stop")->assertNoContent();
            }
        }

        $this->assertSame('stopped', last($types));
        $this->assertLessThan(15, microtime(true) - $startedAt);
        $this->assertSame('Satu', ConversationMessage::query()->where('role', 'assistant')->sole()->content);
        $this->assertClaudeCleanedUp();
    }

    public function test_diam_melewati_batas_waktu_dianggap_gagal(): void
    {
        config(['chat.request_timeout' => 1]);
        $this->fakeClaude(['giliran' => [[[['diam' => 30]]]]]);

        $this->assertSame('Claude Code berhenti sebelum jawabannya selesai. Coba lagi.', last($this->send('Halo', model: $this->claudeModel()))['message']);
        $this->assertClaudeCleanedUp();
    }

    /**
     * @param  list<mixed>  $step
     */
    #[DataProvider('failures')]
    public function test_kegagalan_dijelaskan_tanpa_pindah_model(array $step, string $message): void
    {
        $this->travelTo('2026-12-25 10:00:00');
        $this->fakeClaude(['giliran' => [[$step]]]);

        $events = $this->send('Halo', model: $this->claudeModel());

        $this->assertSame(['failed', $message], [last($events)['type'], last($events)['message']]);
        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{list<mixed>, string}>
     */
    public static function failures(): array
    {
        $failure = fn (string $category, string $text = 'gagal'): array => [
            ['kejadian' => ['type' => 'assistant', 'error' => $category]],
            ['kejadian' => ['type' => 'result', 'subtype' => 'success', 'is_error' => true, 'result' => $text]],
        ];
        $limit = fn (string $time): array => ['kejadian' => ['type' => 'rate_limit_event', 'rate_limit_info' => ['status' => 'rejected', 'resetsAt' => strtotime("{$time} Asia/Singapore")]]];

        return [
            'login berakhir' => [$failure('authentication_failed'), 'Claude Code tidak sedang login dengan langganan Claude. Login lagi lewat Pengaturan.'],
            'jatah habis hari ini' => [[$limit('2026-12-25 15:05'), ...$failure('rate_limit')], 'Jatah langganan Claude Anda habis. Pulih hari ini pukul 15.05. Tunggu atau ganti model.'],
            'jatah habis lain hari' => [[$limit('2026-12-28 09:00'), ...$failure('rate_limit')], 'Jatah langganan Claude Anda habis. Pulih Senin, 28 Desember pukul 09.00. Tunggu atau ganti model.'],
            'jatah habis tanpa waktu' => [$failure('rate_limit'), 'Jatah langganan Claude Anda habis. Tunggu atau ganti model.'],
            'model tidak ada' => [$failure('model_not_found'), 'Model claude-a tidak tersedia di langganan Anda. Ambil ulang daftar model di Pengaturan.'],
            'server sibuk' => [$failure('overloaded'), 'Server Claude sedang sibuk. Coba lagi sebentar lagi.'],
            'terlalu panjang' => [$failure('invalid_request', 'Prompt is too long'), 'Obrolan ini terlalu panjang untuk model claude-a. Mulai obrolan baru atau pilih model lain.'],
            'mati mendadak' => [[['berhenti' => 3]], 'Claude Code berhenti sebelum jawabannya selesai. Coba lagi.'],
        ];
    }

    public function test_login_tanpa_langganan_tidak_dipakai(): void
    {
        $this->fakeClaude(['akun' => ['tokenSource' => 'none'], 'giliran' => [['Halo']]]);

        $this->assertSame('Claude Code tidak sedang login dengan langganan Claude. Login lagi lewat Pengaturan.', last($this->send('Halo', model: $this->claudeModel()))['message']);

        $this->assertCount(0, $this->claudeReceived('pesan'));
    }

    public function test_program_yang_tidak_ada_dijelaskan(): void
    {
        $this->fakeClaude();
        config(['chat.claude.command' => []]);

        $this->assertSame('Claude Code tidak ditemukan di PC ini. Hubungkan lagi lewat Pengaturan.', last($this->send('Halo', model: $this->claudeModel()))['message']);
    }
}
```

**`tests/Feature/ClaudeConnectionTest.php`** (ubah)

```diff
--- a/tests/Feature/ClaudeConnectionTest.php
+++ b/tests/Feature/ClaudeConnectionTest.php
@@ -105,6 +105,19 @@ public function test_tanpa_login_tidak_ada_yang_disimpan(): void
         $this->assertClaudeCleanedUp();
     }
 
+    public function test_mencoba_model_mengirim_satu_pertanyaan_tanpa_alat(): void
+    {
+        $this->fakeClaude(['giliran' => [['Siap']]]);
+        $model = $this->claudeModel();
+
+        $this->postJson("/settings/models/{$model->id}/try", ['make_default' => true])->assertOk()->assertExactJson(['name' => 'claude-a']);
+
+        $this->assertSame(['Balas dengan satu kata: siap'], $this->claudeQuestions());
+        $this->assertNotContains('--allowedTools', $this->claudeReceived('argumen')->sole());
+        $this->assertTrue($model->refresh()->is_default);
+        $this->assertDatabaseEmpty('agent_conversations');
+    }
+
     public function test_penyedia_langganan_tidak_bisa_dibuat_manual_atau_dijadikan_lokal(): void
     {
         $this->post('/settings/providers', ['name' => 'Claude', 'driver' => 'claude-subscription'])->assertSessionHasErrors('driver');
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
php artisan test --compact tests/Feature/ClaudeTurnTest.php tests/Feature/ClaudeConnectionTest.php
```

Hasil: 23 dari 33 tes gagal, karena SDK tidak mengenal jenis provider ini.

- [ ] **Langkah 3: Alat, isi pesan, dan jawaban**

**`app/Claude/ClaudeTools.php`** (baru)

```php
<?php

namespace App\Claude;

use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\ObjectSchema;
use Laravel\Ai\Tools\Request;

/**
 * Alat aplikasi ini, dalam bentuk server MCP yang dikenal Claude Code.
 */
class ClaudeTools
{
    /**
     * @param  list<Tool>  $tools
     */
    public function __construct(private readonly array $tools) {}

    public function isEmpty(): bool
    {
        return $this->tools === [];
    }

    /**
     * Benar kalau Claude Code hanya punya alat dari aplikasi ini, dan semuanya tersambung.
     *
     * @param  list<string>  $reported
     */
    public function match(array $reported): bool
    {
        $offered = array_map(fn (Tool $tool): string => ClaudeProgram::TOOL_PREFIX.$tool->name(), $this->tools);
        sort($offered);
        sort($reported);

        return $offered === $reported;
    }

    /**
     * Balasan untuk permintaan selain pemanggilan alat.
     *
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>|object
     */
    public function answer(array $message): array|object
    {
        return match ($message['method'] ?? null) {
            'initialize' => [
                'protocolVersion' => $message['params']['protocolVersion'] ?? '2025-06-18',
                'capabilities' => ['tools' => (object) []],
                'serverInfo' => ['name' => ClaudeProgram::TOOL_SERVER, 'version' => '1.0.0'],
            ],
            'tools/list' => ['tools' => array_map($this->definition(...), $this->tools)],
            default => (object) [],
        };
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return ?string hasil untuk model, atau kosong kalau usulannya menunggu pengguna
     */
    public function call(string $name, array $arguments, string $callId): ?string
    {
        $tool = $this->find($name);
        $request = new Request($arguments, $callId);

        return match (true) {
            $tool === null => "Alat {$name} tidak ada.",
            $tool instanceof Approvable && $tool->shouldRequestApproval($request) !== null => null,
            default => (string) $tool->handle($request),
        };
    }

    /**
     * Laporan untuk usulan yang sudah diputuskan pengguna.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function report(string $name, array $arguments, string $callId): string
    {
        return (string) $this->find($name)?->handle(new Request($arguments, $callId));
    }

    private function find(string $name): ?Tool
    {
        return array_find($this->tools, fn (Tool $tool): bool => $tool->name() === $name);
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(Tool $tool): array
    {
        $schema = $tool->schema(new JsonSchemaTypeFactory);
        $details = $schema === [] ? [] : (new ObjectSchema($schema))->toSchema();

        return [
            'name' => $tool->name(),
            'description' => (string) $tool->description(),
            'inputSchema' => ['type' => 'object', 'properties' => (object) ($details['properties'] ?? []), 'required' => $details['required'] ?? []],
        ];
    }
}
```

**`app/Claude/ClaudePrompt.php`** (baru)

```php
<?php

namespace App\Claude;

use Laravel\Ai\Files\StoredImage;
use Laravel\Ai\Messages\AssistantMessage;
use Laravel\Ai\Messages\Message;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;

/**
 * Menulis riwayat menjadi satu pesan, karena Claude Code hanya menerima pesan pengguna.
 */
class ClaudePrompt
{
    private const HISTORY = '(Catatan aplikasi: Di bawah ini percakapan sejauh ini. [Pengguna] adalah pesan pengguna, [Kamu] adalah jawabanmu, dan [Hasil alat] adalah balasan alat. '
        .'Alat yang hanya membaca atau mencari tidak dicantumkan di jawaban lama, jadi jangan menyimpulkan bahwa kamu tidak memakainya. '
        .'Balas pesan pengguna yang terakhir saja. Jangan menulis tanda dalam kurung siku itu di jawabanmu. Kalau perlu alat, panggil alatnya, jangan menulis panggilannya sebagai teks.)';

    private const CONTINUE = '(Catatan aplikasi: Jawabanmu yang terakhir belum selesai. Lanjutkan memakai hasil alat di atas, tanpa mengulang kalimat yang sudah kamu tulis.)';

    /**
     * @param  list<Message>  $messages  riwayat yang sudah disiapkan, diakhiri pesan yang harus dijawab
     * @param  bool  $isResuming  benar kalau jawaban terakhir dijeda dan sekarang dilanjutkan
     * @return list<array<string, mixed>>
     */
    public static function content(array $messages, bool $isResuming = false): array
    {
        if (count($messages) === 1 && $messages[0] instanceof UserMessage) {
            return [...self::images($messages[0]), self::text((string) $messages[0]->content)];
        }

        return [
            self::text(self::HISTORY),
            ...array_merge(...array_map(self::blocks(...), $messages)),
            ...$isResuming ? [self::text(self::CONTINUE)] : [],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function blocks(Message $message): array
    {
        return match (true) {
            $message instanceof UserMessage => [...self::images($message), self::text("[Pengguna]\n{$message->content}")],
            $message instanceof ToolResultMessage => $message->toolResults
                ->map(fn (ToolResult $result): array => self::text("[Hasil alat {$result->name}]\n{$result->text()}"))->values()->all(),
            $message instanceof AssistantMessage => [
                ...trim((string) $message->content) === '' ? [] : [self::text("[Kamu]\n{$message->content}")],
                ...$message->toolCalls->map(fn (ToolCall $call): array => self::text(
                    "[Kamu memanggil alat {$call->name}]\n".json_encode((object) $call->arguments, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)
                ))->values()->all(),
            ],
            default => [],
        };
    }

    /**
     * @return list<array<string, mixed>>
     */
    private static function images(UserMessage $message): array
    {
        return $message->attachments->whereInstanceOf(StoredImage::class)->map(fn (StoredImage $image): array => [
            'type' => 'image',
            'source' => ['type' => 'base64', 'media_type' => $image->mimeType(), 'data' => base64_encode($image->content())],
        ])->values()->all();
    }

    /**
     * @return array{type: string, text: string}
     */
    private static function text(string $text): array
    {
        return ['type' => 'text', 'text' => $text];
    }
}
```

**`app/Claude/Waiting.php`** (baru)

```php
<?php

namespace App\Claude;

/**
 * Tanda bahwa Claude Code masih bekerja tanpa mengirim apa pun.
 */
final readonly class Waiting {}
```

**`app/Claude/ClaudeAnswer.php`** (baru)

```php
<?php

namespace App\Claude;

use App\Ai\PrepareMessagesForModel;
use Generator;
use Illuminate\Support\Str;
use IteratorAggregate;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Responses\Data\ToolResult;
use Laravel\Ai\Streaming\Events;
use Laravel\Ai\Streaming\Events\StreamEvent;

/**
 * Satu jawaban dari Claude Code. Kejadiannya sama dengan aliran dari SDK, dan prosesnya selalu diakhiri
 * saat jawabannya selesai, dijeda, gagal, atau tidak dibaca lagi.
 *
 * @implements IteratorAggregate<int, StreamEvent|Waiting>
 */
class ClaudeAnswer implements IteratorAggregate
{
    /** Kesempatan untuk menjawab setelah alatnya habis. Setelah itu Claude Code berhenti sendiri. */
    private const SPARE_STEPS = 2;

    /** @var list<array<string, mixed>> */
    private array $steps = [];

    private bool $isPaused = false;

    private ?string $errorCategory = null;

    private ?int $resetsAt = null;

    /**
     * @param  list<array<string, mixed>>  $content  isi pesan dari ClaudePrompt
     * @param  int  $maxSteps  langkah terakhir hanya untuk menjawab, seperti di SDK
     */
    public function __construct(
        private readonly ClaudeProgram $program,
        private readonly string $instructions,
        private readonly string $model,
        private readonly array $content,
        private readonly ClaudeTools $tools = new ClaudeTools([]),
        private readonly int $maxSteps = 1,
        private readonly ?int $quietSeconds = null,
    ) {}

    /**
     * @return Generator<int, StreamEvent|Waiting>
     */
    public function getIterator(): Generator
    {
        $process = $this->program->open($this->instructions, $this->model, ! $this->tools->isEmpty(), $this->maxSteps + self::SPARE_STEPS);

        try {
            $process->initialize();

            foreach ($process->messages($this->quietSeconds ?? (int) config('chat.request_timeout')) as $message) {
                if ($message === null) {
                    yield new Waiting;
                } elseif (ClaudeProcess::opening($message)) {
                    $process->ask($this->content);
                } elseif ($message['type'] === 'control_request') {
                    yield from $this->serve($process, $message);
                } elseif ($message['type'] === 'result') {
                    $this->finish($message);

                    return;
                } else {
                    yield from $this->read($message);
                }

                if ($this->isPaused) {
                    return;
                }
            }

            throw ClaudeFailed::stopped('Proses berakhir tanpa hasil. '.$process->errorOutput());
        } finally {
            $process->stop();
        }
    }

    /** Benar kalau ada usulan yang menunggu keputusan pengguna. */
    public function isPaused(): bool
    {
        return $this->isPaused;
    }

    /**
     * Langkah jawaban ini, dalam bentuk yang disimpan SDK.
     *
     * @return list<array<string, mixed>>
     */
    public function steps(): array
    {
        return array_values(array_filter($this->steps, fn (array $step): bool => $step['content'] !== '' || $step['tool_calls'] !== []));
    }

    /**
     * @param  array<string, mixed>  $message
     * @return Generator<int, StreamEvent>
     */
    private function read(array $message): Generator
    {
        // Dikirim sebelum model diminta menjawab, jadi alat yang tidak dikenal belum sempat berjalan.
        if ($message['type'] === 'system' && ($message['subtype'] ?? null) === 'init' && ! $this->tools->match($message['tools'] ?? [])) {
            throw ClaudeFailed::unexpectedTools($message['tools'] ?? []);
        }

        if ($message['type'] === 'assistant') {
            $this->errorCategory = $message['error'] ?? $this->errorCategory;
        } elseif ($message['type'] === 'rate_limit_event' && ($message['rate_limit_info']['status'] ?? null) === 'rejected') {
            $this->resetsAt = $message['rate_limit_info']['resetsAt'] ?? null;
        } elseif ($message['type'] === 'stream_event') {
            yield from $this->stream($message['event']);
        }
    }

    /**
     * @param  array<string, mixed>  $event
     * @return Generator<int, StreamEvent>
     */
    private function stream(array $event): Generator
    {
        $id = (string) Str::uuid();
        $block = $event['content_block'] ?? [];
        $delta = $event['delta'] ?? [];

        if ($event['type'] === 'message_start') {
            $this->steps[] = ['content' => '', 'tool_calls' => [], 'reasoning' => '', 'replay_blocks' => [], 'provider_tool_calls' => []];
        } elseif (($block['type'] ?? null) === 'tool_use') {
            yield new Events\ToolInputStart($id, $block['id'], $this->shortName($block['name']), time());
        } elseif (($delta['type'] ?? null) === 'text_delta') {
            $this->steps[array_key_last($this->steps)]['content'] .= $delta['text'];

            yield new Events\TextDelta($id, $id, $delta['text'], time());
        } elseif (($delta['type'] ?? null) === 'input_json_delta') {
            yield new Events\ToolInputDelta($id, $id, $delta['partial_json'] ?? '', time());
        } elseif (($delta['type'] ?? null) === 'thinking_delta') {
            yield new Events\ReasoningDelta($id, $id, $delta['thinking'] ?? '', time());
        }
    }

    /**
     * Layani server alat. Alatnya berjalan di proses ini, karena batas dan catatan satu giliran ada di sini.
     *
     * @param  array<string, mixed>  $request
     * @return Generator<int, StreamEvent>
     */
    private function serve(ClaudeProcess $process, array $request): Generator
    {
        $message = $request['request']['message'] ?? [];

        if (($message['method'] ?? null) !== 'tools/call') {
            $process->reply($request, $this->tools->answer($message));

            return;
        }

        $call = new ToolCall(
            (string) ($message['params']['_meta']['claudecode/toolUseId'] ?? Str::uuid()),
            $this->shortName((string) $message['params']['name']),
            $message['params']['arguments'] ?? [],
        );

        yield new Events\ToolCall($call->id, $call, time());

        $result = count($this->steps) >= $this->maxSteps ? PrepareMessagesForModel::TOOLS_USED_UP : $this->tools->call($call->name, $call->arguments, $call->id);

        $this->steps[array_key_last($this->steps)]['tool_calls'][] = [
            'id' => $call->id, 'name' => $call->name, 'arguments' => $call->arguments, 'result_id' => null,
            ...$result === null ? ['approval_reason' => null] : ['result' => $result],
        ];

        if ($result === null) {
            $this->isPaused = true;

            return;
        }

        yield new Events\ToolResult($call->id, new ToolResult($call->id, $call->name, $call->arguments, $result), true, null, time());

        $process->reply($request, ['content' => [['type' => 'text', 'text' => $result]]]);
    }

    /**
     * @param  array<string, mixed>  $result
     */
    private function finish(array $result): void
    {
        if (! ($result['is_error'] ?? false)) {
            return;
        }

        $detail = is_string($result['result'] ?? null) ? $result['result'] : implode(' ', $result['errors'] ?? [(string) ($result['subtype'] ?? '')]);

        throw ClaudeFailed::reported($this->errorCategory, $detail, $this->model, $this->resetsAt);
    }

    private function shortName(string $tool): string
    {
        return Str::after($tool, ClaudeProgram::TOOL_PREFIX);
    }
}
```

**`app/Ai/PrepareMessagesForModel.php`** (ubah)

```diff
--- a/app/Ai/PrepareMessagesForModel.php
+++ b/app/Ai/PrepareMessagesForModel.php
@@ -19,7 +19,7 @@
  */
 class PrepareMessagesForModel
 {
-    private const TOOLS_USED_UP = '(Catatan aplikasi: Alat tidak bisa dipakai lagi. Jawab pengguna sekarang dengan yang sudah kamu ketahui. Jangan menulis panggilan alat.)';
+    public const TOOLS_USED_UP = '(Catatan aplikasi: Alat tidak bisa dipakai lagi. Jawab pengguna sekarang dengan yang sudah kamu ketahui. Jangan menulis panggilan alat.)';
 
     private const UNANSWERED = '(Pesan ini tidak sempat dijawab karena dihentikan atau gagal.)';
 
```

**`app/Ai/ModelProbe.php`** (ubah)

```diff
--- a/app/Ai/ModelProbe.php
+++ b/app/Ai/ModelProbe.php
@@ -2,8 +2,12 @@
 
 namespace App\Ai;
 
+use App\Claude\ClaudeAnswer;
+use App\Claude\ClaudeProgram;
+use App\Claude\ClaudePrompt;
 use App\Models\Provider;
 use App\Models\ProviderModel;
+use Laravel\Ai\Messages\UserMessage;
 use Laravel\Ai\Models\ConversationMessage;
 
 use function Laravel\Ai\agent;
@@ -15,7 +19,11 @@ class ModelProbe
 {
     private const TIMEOUT = 60;
 
-    public function __construct(private readonly ProviderRegistry $registry) {}
+    private const INSTRUCTIONS = 'Jawab sesingkat mungkin.';
+
+    private const MESSAGE = 'Balas dengan satu kata: siap';
+
+    public function __construct(private readonly ProviderRegistry $registry, private readonly ClaudeProgram $claude) {}
 
     /**
      * Kirim satu pesan pendek tanpa data pengguna. Kegagalannya dilempar sebagai exception.
@@ -25,8 +33,14 @@ public function try(ProviderModel $model): void
         // PHP di Windows berhenti setelah 30 detik, padahal model yang berpikir bisa lebih lama.
         set_time_limit(180);
 
-        agent(instructions: 'Jawab sesingkat mungkin.')->prompt(
-            'Balas dengan satu kata: siap',
+        if ($model->provider->driver === ProviderDriver::ClaudeSubscription) {
+            iterator_count(new ClaudeAnswer($this->claude, self::INSTRUCTIONS, $model->model, ClaudePrompt::content([new UserMessage(self::MESSAGE)]), quietSeconds: self::TIMEOUT));
+
+            return;
+        }
+
+        agent(instructions: self::INSTRUCTIONS)->prompt(
+            self::MESSAGE,
             provider: $this->registry->register($model->provider),
             model: $model->model,
             timeout: self::TIMEOUT,
```

- [ ] **Langkah 4: Satu giliran, termasuk lanjutannya**

**`app/Ai/ChatAgent.php`** (ubah)

```diff
--- a/app/Ai/ChatAgent.php
+++ b/app/Ai/ChatAgent.php
@@ -29,14 +29,18 @@
 use Laravel\Ai\Contracts\HasTools;
 use Laravel\Ai\Contracts\RemembersConversations;
 use Laravel\Ai\Contracts\Tool;
+use Laravel\Ai\Messages\Message;
+use Laravel\Ai\Messages\UserMessage;
 use Laravel\Ai\Promptable;
 
-#[MaxSteps(10)]
+#[MaxSteps(self::MAX_STEPS)]
 class ChatAgent implements Agent, HasMiddleware, HasTools, RemembersConversations
 {
     use Promptable;
     use RemembersConversationsTrait;
 
+    public const MAX_STEPS = 10;
+
     public function __construct(
         private readonly ProviderModel $model,
         private readonly TurnContext $context,
@@ -96,7 +100,23 @@ public function messages(): iterable
 
     public function middleware(): array
     {
-        return [new PrepareMessagesForModel($this->model->supports_images, $this->skillReminder())];
+        return [$this->preparation()];
+    }
+
+    /**
+     * Riwayat dan pertanyaannya seperti yang diterima model, untuk penyedia yang tidak lewat SDK.
+     *
+     * @param  ?UserMessage  $question  kosong kalau jawaban yang dijeda sedang dilanjutkan
+     * @return list<Message>
+     */
+    public function preparedMessages(?UserMessage $question): array
+    {
+        return $this->preparation()->prepare([...$this->messages(), ...$question === null ? [] : [$question]]);
+    }
+
+    private function preparation(): PrepareMessagesForModel
+    {
+        return new PrepareMessagesForModel($this->model->supports_images, $this->skillReminder());
     }
 
     /**
```

**`app/Claude/ClaudeTurn.php`** (baru)

```php
<?php

namespace App\Claude;

use App\Ai\ChatAgent;
use App\Chat\PendingTurn;
use Laravel\Ai\Approvals\PendingApproval;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Messages\UserMessage;
use Laravel\Ai\Responses\Data\ToolResult;

/**
 * Satu giliran obrolan yang dijawab Claude Code, termasuk melanjutkan jawaban yang dijeda.
 */
class ClaudeTurn
{
    /**
     * @param  list<array<string, mixed>>  $earlierSteps  langkah sebelum jawabannya dijeda, sudah berisi laporan usulannya
     */
    private function __construct(public readonly ClaudeAnswer $answer, private readonly array $earlierSteps) {}

    public static function start(ClaudeProgram $program, PendingTurn $turn, ChatAgent $agent): self
    {
        $tools = new ClaudeTools($agent->tools());
        $steps = $turn->resumes->steps ?? [];
        $reports = [];

        foreach ($steps as $number => $step) {
            foreach ($step['tool_calls'] as $index => $call) {
                if (PendingApproval::isPending($call)) {
                    $report = $tools->report($call['name'], $call['arguments'], $call['id']);
                    $steps[$number]['tool_calls'][$index]['result'] = $report;
                    $reports[] = new ToolResult($call['id'], $call['name'], $call['arguments'], $report);
                }
            }
        }

        $messages = $agent->preparedMessages($turn->resumes === null ? new UserMessage($turn->text, $turn->attachments()) : null);

        return new self(new ClaudeAnswer(
            $program,
            $agent->instructions(),
            $turn->model->model,
            ClaudePrompt::content([...$messages, ...$reports === [] ? [] : [new ToolResultMessage(collect($reports))]], $turn->resumes !== null),
            $tools,
            ChatAgent::MAX_STEPS,
        ), $steps);
    }

    /**
     * Semua langkah jawaban ini, dari sebelum dijeda sampai sekarang.
     *
     * @return list<array<string, mixed>>
     */
    public function steps(): array
    {
        return [...$this->earlierSteps, ...$this->answer->steps()];
    }
}
```

**`app/Chat/TurnRecorder.php`** (ubah)

```diff
--- a/app/Chat/TurnRecorder.php
+++ b/app/Chat/TurnRecorder.php
@@ -61,6 +61,27 @@ public function recordCompleted(PendingTurn $turn, ?string $messageId, TurnConte
         });
     }
 
+    /**
+     * Simpan jawaban dari penyedia yang tidak lewat SDK.
+     *
+     * @param  list<array<string, mixed>>  $steps  langkah jawabannya. Saat dilanjutkan, termasuk langkah sebelum dijeda
+     */
+    public function recordAnswered(PendingTurn $turn, string $text, array $steps, bool $isPaused, TurnContext $context): void
+    {
+        $status = $isPaused ? MessageStatus::Paused : MessageStatus::Completed;
+
+        DB::transaction(function () use ($turn, $text, $steps, $status, $context): void {
+            if ($turn->resumes !== null) {
+                $this->updateResumed($turn, $text, $status, $context, [], $steps);
+
+                return;
+            }
+
+            $this->storeUserMessage($turn);
+            $this->storeAnswer($turn, $text, $status, $context, [], $steps);
+        });
+    }
+
     public function recordStopped(PendingTurn $turn, string $partial, TurnContext $context): void
     {
         DB::transaction(function () use ($turn, $partial, $context): void {
@@ -149,8 +170,9 @@ private function storeUserMessage(PendingTurn $turn): void
 
     /**
      * @param  array<string, mixed>  $meta
+     * @param  list<array<string, mixed>>  $steps
      */
-    private function storeAnswer(PendingTurn $turn, string $text, MessageStatus $status, TurnContext $context, array $meta): void
+    private function storeAnswer(PendingTurn $turn, string $text, MessageStatus $status, TurnContext $context, array $meta, array $steps = []): void
     {
         $answer = ConversationMessage::query()->create([
             'id' => (string) Str::uuid7(),
@@ -161,7 +183,7 @@ private function storeAnswer(PendingTurn $turn, string $text, MessageStatus $sta
             'role' => 'assistant',
             'content' => $text,
             'attachments' => [],
-            'steps' => [],
+            'steps' => $steps,
             'usage' => [],
             'meta' => ['provider' => $turn->model->provider->sdkName(), ...$this->meta($turn, $context), ...$meta],
             'status' => $status,
@@ -175,14 +197,16 @@ private function storeAnswer(PendingTurn $turn, string $text, MessageStatus $sta
      * Tambahkan lanjutannya ke jawaban yang tadi dijeda. Pertanyaannya sudah tersimpan sejak awal.
      *
      * @param  array<string, mixed>  $meta
+     * @param  list<array<string, mixed>>|null  $steps  kosong kalau langkahnya tidak berubah
      */
-    private function updateResumed(PendingTurn $turn, string $text, MessageStatus $status, TurnContext $context, array $meta): void
+    private function updateResumed(PendingTurn $turn, string $text, MessageStatus $status, TurnContext $context, array $meta, ?array $steps = null): void
     {
         // Diambil ulang karena SDK bisa saja sudah mengubahnya. Yang dipertahankan adalah isi sebelum dilanjutkan.
         ConversationMessage::query()->findOrFail($turn->resumes->id)->update([
             'content' => implode("\n\n", array_filter([(string) $turn->resumes->content, $text], filled(...))),
             'status' => $status,
             'meta' => [...$turn->resumes->meta, ...$this->meta($turn, $context), ...$meta],
+            ...$steps === null ? [] : ['steps' => $steps],
         ]);
 
         $this->attach($turn, $turn->resumes->id);
```

**`app/Chat/SendMessage.php`** (ubah)

```diff
--- a/app/Chat/SendMessage.php
+++ b/app/Chat/SendMessage.php
@@ -4,8 +4,12 @@
 
 use App\Ai\ChatAgent;
 use App\Ai\ErrorTranslator;
+use App\Ai\ProviderDriver;
 use App\Ai\ProviderRegistry;
 use App\Ai\ToolActivity;
+use App\Claude\ClaudeProgram;
+use App\Claude\ClaudeTurn;
+use App\Claude\Waiting;
 use Generator;
 use Laravel\Ai\Approvals\Decision;
 use Laravel\Ai\Approvals\Decisions;
@@ -27,6 +31,7 @@ public function __construct(
         private readonly TurnRecorder $recorder,
         private readonly Proposals $proposals,
         private readonly ErrorTranslator $errors,
+        private readonly ClaudeProgram $claude,
     ) {}
 
     /**
@@ -51,15 +56,15 @@ public function handle(PendingTurn $turn): Generator
         try {
             yield ['type' => 'started', 'turn_id' => $turnId, 'conversation_id' => $turn->conversationId];
 
-            $stream = (new ChatAgent($turn->model, $context, isResuming: $turn->resumes !== null))
-                ->continue($turn->conversationId, as: $turn->user)
-                ->stream(
-                    $turn->resumes === null ? $turn->text : $this->decisions($turn->resumes),
-                    $turn->attachments(),
-                    provider: $this->registry->register($provider),
-                    model: $turn->model->model,
-                    timeout: (int) config('chat.request_timeout'),
-                );
+            $agent = (new ChatAgent($turn->model, $context, isResuming: $turn->resumes !== null))->continue($turn->conversationId, as: $turn->user);
+            $claude = $provider->driver === ProviderDriver::ClaudeSubscription ? ClaudeTurn::start($this->claude, $turn, $agent) : null;
+            $stream = $claude?->answer ?? $agent->stream(
+                $turn->resumes === null ? $turn->text : $this->decisions($turn->resumes),
+                $turn->attachments(),
+                provider: $this->registry->register($provider),
+                model: $turn->model->model,
+                timeout: (int) config('chat.request_timeout'),
+            );
 
             foreach ($stream as $event) {
                 if ($this->turns->stopRequested($turnId)) {
@@ -92,10 +97,16 @@ public function handle(PendingTurn $turn): Generator
                 } elseif ($event instanceof ReasoningDelta) {
                     // Dikirim setiap kali, karena nginx memutus aliran yang diam selama 60 detik.
                     yield ['type' => 'thinking'];
+                } elseif ($event instanceof Waiting) {
+                    yield ['type' => 'progress'];
                 }
             }
 
-            $this->recorder->recordCompleted($turn, $stream->assistantMessageId, $context);
+            if ($claude === null) {
+                $this->recorder->recordCompleted($turn, $stream->assistantMessageId, $context);
+            } else {
+                $this->recorder->recordAnswered($turn, $partial, $claude->steps(), $claude->answer->isPaused(), $context);
+            }
 
             yield ['type' => 'done'];
         } catch (Throwable $exception) {
```

- [ ] **Langkah 5: Jalankan tes**

```powershell
vendor\bin\pint --dirty --format agent
php artisan test --compact
```

Hasil: 435 tes lulus.

- [ ] **Langkah 6: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --no-merges --format=%an)" -c user.email="$(git log -1 --no-merges --format=%ae)" commit -m "feat: mengobrol dengan langganan Claude lewat Claude Code" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 3: Panduan di Pengaturan

**Files:**
- Create: `resources/js/Components/ClaudeSignIn.vue`
- Modify: `resources/js/Components/ConnectWizard.vue`, `resources/js/Components/ProviderCard.vue`, `resources/js/Components/ProviderForm.vue`, `resources/js/Pages/Settings.vue`, `resources/js/lib/connect.js`
- Test: `resources/js/lib/connect.test.js`

**Interfaces:**
- Consumes: `GET /settings/claude`, `POST /settings/claude/sign-in`, `POST /settings/connections`, dan `uses_account` dari tugas 1.
- Produces:
  - `guideButtons(guides)`, `signInState(status)`, dan `planName(plan)` di `resources/js/lib/connect.js`
  - `ClaudeSignIn.vue` (`action`, `isWorking`; `ready`, `cancel`)
  - `ConnectWizard.vue` menerima `keyGuide` untuk **Pakai API key saja**

- [ ] **Langkah 1: Tulis tes yang gagal**

**`resources/js/lib/connect.test.js`** (ubah)

```diff
--- a/resources/js/lib/connect.test.js
+++ b/resources/js/lib/connect.test.js
@@ -1,13 +1,47 @@
 import { describe, expect, it } from 'vitest';
-import { availableGuides } from './connect';
+import { availableGuides, guideButtons, planName, signInState } from './connect';
+
+const labels = (guides) => guides.map(({ button, name }) => button ?? name);
 
 describe('availableGuides', () => {
-    it('menawarkan Gemini dan Claude kalau keduanya belum ada', () => {
-        expect(availableGuides([{ driver: 'openai-compatible' }]).map(({ name }) => name)).toEqual(['Gemini', 'Claude']);
+    it('menawarkan semua panduan kalau belum ada yang terhubung', () => {
+        expect(labels(availableGuides([{ driver: 'openai-compatible' }]))).toEqual(['Claude', 'Gemini', 'Claude dengan API key']);
     });
 
     it('tidak menawarkan penyedia yang sudah ada', () => {
-        expect(availableGuides([{ driver: 'anthropic' }]).map(({ name }) => name)).toEqual(['Gemini']);
-        expect(availableGuides([{ driver: 'anthropic' }, { driver: 'gemini' }])).toEqual([]);
+        expect(labels(availableGuides([{ driver: 'anthropic' }]))).toEqual(['Claude', 'Gemini']);
+        expect(availableGuides([{ driver: 'anthropic' }, { driver: 'gemini' }, { driver: 'claude-subscription' }])).toEqual([]);
+    });
+});
+
+describe('guideButtons', () => {
+    const buttons = (...drivers) => labels(guideButtons(availableGuides(drivers.map((driver) => ({ driver })))));
+
+    it('mendahulukan langganan Claude', () => {
+        expect(buttons()).toEqual(['Claude', 'Gemini']);
+        expect(buttons('anthropic')).toEqual(['Claude', 'Gemini']);
+    });
+
+    it('menawarkan API key Claude setelah langganannya terhubung', () => {
+        expect(buttons('claude-subscription')).toEqual(['Gemini', 'Claude dengan API key']);
+    });
+});
+
+describe('signInState', () => {
+    const status = { installed: true, signed_in: false, other_account: false, plan: null };
+
+    it('membedakan keadaan Claude Code', () => {
+        expect(signInState(null)).toBeNull();
+        expect(signInState({ ...status, installed: false })).toBe('missing');
+        expect(signInState(status)).toBe('signed-out');
+        expect(signInState({ ...status, other_account: true })).toBe('other-account');
+        expect(signInState({ ...status, signed_in: true })).toBe('ready');
+    });
+});
+
+describe('planName', () => {
+    it('menulis nama paket', () => {
+        expect(planName('pro')).toBe('Claude Pro');
+        expect(planName(null)).toBe('Claude');
     });
 });
```

- [ ] **Langkah 2: Jalankan dan pastikan gagal**

```powershell
npm test
```

Hasil: 6 dari 84 tes gagal, karena fungsinya belum ada.

- [ ] **Langkah 3: Isi panduan dan langkah login**

**`resources/js/lib/connect.js`** (ubah)

```diff
--- a/resources/js/lib/connect.js
+++ b/resources/js/lib/connect.js
@@ -1,8 +1,16 @@
 /** Panduan untuk penyedia yang bisa disambungkan langkah demi langkah. */
 export const GUIDES = [
+    {
+        driver: 'claude-subscription',
+        name: 'Claude',
+        steps: ['account', 'model'],
+        usage: 'Ini memakai sedikit jatah langganan.',
+    },
     {
         driver: 'gemini',
         name: 'Gemini',
+        steps: ['key', 'paste', 'model'],
+        usage: 'Ini memakai sedikit kredit.',
         keyPage: 'Google AI Studio',
         keyUrl: 'https://aistudio.google.com/apikey',
         credit: 'Langganan Google AI Pro dan Ultra memuat kredit API bulanan. Kredit itu harus diklaim dulu di Google AI Studio.',
@@ -12,6 +20,9 @@ export const GUIDES = [
     {
         driver: 'anthropic',
         name: 'Claude',
+        button: 'Claude dengan API key',
+        steps: ['key', 'paste', 'model'],
+        usage: 'Ini memakai sedikit kredit.',
         keyPage: 'Claude Console',
         keyUrl: 'https://platform.claude.com/settings/keys',
         credit: 'Langganan Max dan Ultra memuat kredit API bulanan yang harus diklaim dulu. Langganan Pro tidak memuatnya, jadi kreditnya dibeli terpisah.',
@@ -23,3 +34,29 @@ export const GUIDES = [
 export function availableGuides(providers) {
     return GUIDES.filter((guide) => !providers.some(({ driver }) => driver === guide.driver));
 }
+
+/** Panduan API key Claude ditawarkan di dalam panduan langganannya, supaya tombolnya tidak ganda. */
+export function guideButtons(guides) {
+    return guides.filter(({ driver }) => driver !== 'anthropic' || !guides.some((guide) => guide.driver === 'claude-subscription'));
+}
+
+/** Keadaan Claude Code menurut server, atau null kalau belum diperiksa. */
+export function signInState(status) {
+    if (!status) {
+        return null;
+    }
+
+    if (!status.installed) {
+        return 'missing';
+    }
+
+    if (status.signed_in) {
+        return 'ready';
+    }
+
+    return status.other_account ? 'other-account' : 'signed-out';
+}
+
+export function planName(plan) {
+    return plan ? `Claude ${plan[0].toUpperCase()}${plan.slice(1)}` : 'Claude';
+}
```

**`resources/js/Components/ClaudeSignIn.vue`** (baru)

```vue
<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { planName, signInState } from '../lib/connect';
import { get, post } from '../lib/http';

defineProps({
    action: { type: String, required: true },
    isWorking: { type: Boolean, default: false },
});

defineEmits(['ready', 'cancel']);

const status = ref(null);
const task = ref('');
const problem = ref('');
const state = computed(() => signInState(status.value));

const leaving = new AbortController();

async function run(name, action) {
    task.value = name;
    problem.value = '';

    try {
        status.value = await action();
    } catch (error) {
        if (!leaving.signal.aborted) {
            problem.value = error.message;
        }
    } finally {
        task.value = '';
    }
}

const check = () => run('check', () => get('/settings/claude'));
const signIn = () => run('login', async () => (await post('/settings/claude/sign-in', {}, leaving.signal)).json());

onMounted(check);
onBeforeUnmount(() => leaving.abort());
</script>

<template>
    <div class="space-y-4 text-sm">
        <p>Claude dipakai lewat Claude Code, program resmi Anthropic di PC ini. Aplikasi ini tidak pernah melihat atau menyimpan data login Anda.</p>

        <p v-if="task === 'check'" role="status">Memeriksa Claude Code…</p>
        <p v-else-if="task === 'login'" role="status">Selesaikan login di halaman Anthropic yang terbuka di browser. Setelah itu, kembali ke sini.</p>
        <template v-else-if="state === 'missing'">
            <p>Claude Code belum terpasang. Buka PowerShell, jalankan perintah resmi ini, lalu klik Periksa lagi.</p>
            <code class="block rounded-lg bg-stone-100 p-3 select-all dark:bg-stone-800">irm https://claude.ai/install.ps1 | iex</code>
            <a href="https://code.claude.com/docs/en/setup" target="_blank" rel="noopener noreferrer" class="underline">Panduan pemasangan</a>
        </template>
        <p v-else-if="state === 'signed-out'">Anda belum login. Login ini juga berlaku untuk Claude Code di luar aplikasi ini.</p>
        <p v-else-if="state === 'other-account'">Claude Code sedang memakai akun API, bukan langganan. Login dengan langganan juga mengganti akun Claude Code di luar aplikasi ini.</p>
        <template v-else-if="state === 'ready'">
            <p class="rounded-lg border border-teal-300 bg-teal-50 p-3 text-teal-900 dark:border-teal-900 dark:bg-teal-950 dark:text-teal-200" role="status">Sudah login dengan langganan {{ planName(status.plan) }}.</p>
            <p>Jatahnya dibagi dengan pemakaian Claude Anda yang lain. Selain isi obrolan, Claude Code mengirim email akun, tanggal, dan versi Windows ke Anthropic.</p>
        </template>

        <p v-if="problem" class="rounded-lg border border-red-300 bg-red-50 p-3 text-red-900 dark:border-red-900 dark:bg-red-950 dark:text-red-200" role="alert">{{ problem }}</p>

        <div class="flex flex-wrap items-center justify-end gap-2">
            <slot />
            <button type="button" class="button" :disabled="isWorking" @click="$emit('cancel')">Batal</button>
            <button v-if="state !== 'ready'" type="button" class="button" :disabled="task !== ''" @click="check">Periksa lagi</button>
            <button v-if="state === 'signed-out' || state === 'other-account'" type="button" class="button button-primary" :disabled="task !== ''" @click="signIn">{{ task === 'login' ? 'Menunggu login…' : 'Login' }}</button>
            <button v-if="state === 'ready'" type="button" class="button button-primary" :disabled="isWorking" @click="$emit('ready')">{{ isWorking ? 'Mengambil daftar model…' : action }}</button>
        </div>
    </div>
</template>
```

**`resources/js/Components/ConnectWizard.vue`** (ubah)

```diff
--- a/resources/js/Components/ConnectWizard.vue
+++ b/resources/js/Components/ConnectWizard.vue
@@ -1,10 +1,13 @@
 <script setup>
 import { Link, router } from '@inertiajs/vue3';
-import { nextTick, onMounted, ref, useId, useTemplateRef } from 'vue';
+import { computed, nextTick, onMounted, ref, useId, useTemplateRef } from 'vue';
 import { post } from '../lib/http';
+import ClaudeSignIn from './ClaudeSignIn.vue';
 
 const props = defineProps({
     guide: { type: Object, required: true },
+    // Panduan API key untuk penyedia yang sama, kalau masih bisa dipakai.
+    keyGuide: { type: Object, default: null },
 });
 
 const emit = defineEmits(['close']);
@@ -13,7 +16,15 @@ const id = useId();
 const dialog = useTemplateRef('dialog');
 const heading = useTemplateRef('heading');
 
-const step = ref(1);
+const guide = ref(props.guide);
+const step = ref(props.guide.steps[0]);
+const position = computed(() => guide.value.steps.indexOf(step.value) + 1);
+const title = computed(() => ({
+    account: `Pakai langganan ${guide.value.name}`,
+    key: `Buat API key ${guide.value.name}`,
+    paste: 'Tempel API key',
+    model: 'Pilih model dan coba',
+})[step.value]);
 const apiKey = ref('');
 const models = ref([]);
 const chosen = ref('');
@@ -43,13 +54,19 @@ async function send(action) {
     }
 }
 
+function useApiKey() {
+    guide.value = props.keyGuide;
+
+    return goTo('key');
+}
+
 function connect() {
     return send(async () => {
-        const response = await post('/settings/connections', { driver: props.guide.driver, api_key: apiKey.value.trim() });
+        const response = await post('/settings/connections', { driver: guide.value.driver, api_key: apiKey.value.trim() });
 
         models.value = (await response.json()).models;
         apiKey.value = '';
-        await goTo(3);
+        await goTo('model');
     });
 }
 
@@ -64,7 +81,7 @@ function tryModel() {
 
 /** Provider baru muncul di Pengaturan setelah dialog ditutup. */
 function close() {
-    if (step.value === 3) {
+    if (step.value === 'model') {
         router.reload();
     }
 
@@ -91,13 +108,17 @@ onMounted(() => dialog.value.showModal());
     >
         <div class="space-y-5 p-6">
             <header>
-                <p class="text-sm text-stone-600 dark:text-stone-400">Langkah {{ step }} dari 3</p>
+                <p class="text-sm text-stone-600 dark:text-stone-400">Langkah {{ position }} dari {{ guide.steps.length }}</p>
                 <h2 :id="`${id}-judul`" ref="heading" tabindex="-1" class="font-semibold outline-none">
-                    {{ step === 1 ? `Buat API key ${guide.name}` : step === 2 ? 'Tempel API key' : 'Pilih model dan coba' }}
+                    {{ title }}
                 </h2>
             </header>
 
-            <div v-if="step === 1" class="space-y-4 text-sm">
+            <ClaudeSignIn v-if="step === 'account'" action="Pakai langganan ini" :is-working="isWorking" @ready="connect" @cancel="dialog.close()">
+                <button v-if="keyGuide" type="button" class="mr-auto underline" :disabled="isWorking" @click="useApiKey">Pakai API key saja</button>
+            </ClaudeSignIn>
+
+            <div v-else-if="step === 'key'" class="space-y-4 text-sm">
                 <p>Buka {{ guide.keyPage }}, masuk dengan akun Anda, lalu buat API key baru dan salin.</p>
                 <a :href="guide.keyUrl" target="_blank" rel="noopener noreferrer" class="button inline-block">Buka {{ guide.keyPage }}</a>
                 <p>
@@ -107,24 +128,24 @@ onMounted(() => dialog.value.showModal());
                 <p v-if="guide.warning" class="rounded-lg border border-amber-300 bg-amber-50 p-3 text-amber-900 dark:border-amber-900 dark:bg-amber-950 dark:text-amber-200">{{ guide.warning }}</p>
                 <div class="flex justify-end gap-2">
                     <button type="button" class="button" @click="dialog.close()">Batal</button>
-                    <button type="button" class="button button-primary" @click="goTo(2)">Key sudah disalin</button>
+                    <button type="button" class="button button-primary" @click="goTo('paste')">Key sudah disalin</button>
                 </div>
             </div>
 
-            <form v-else-if="step === 2" class="space-y-4 text-sm" @submit.prevent="connect">
+            <form v-else-if="step === 'paste'" class="space-y-4 text-sm" @submit.prevent="connect">
                 <label class="block space-y-1">
                     <span class="font-medium">API key {{ guide.name }}</span>
                     <input v-model="apiKey" type="password" class="field" autocomplete="off" spellcheck="false" :disabled="isWorking" />
                 </label>
                 <p class="text-stone-600 dark:text-stone-400">Key disimpan terenkripsi di PC ini, dan hanya dikirim ke {{ guide.name }}.</p>
                 <div class="flex justify-end gap-2">
-                    <button type="button" class="button" :disabled="isWorking" @click="goTo(1)">Kembali</button>
+                    <button type="button" class="button" :disabled="isWorking" @click="goTo('key')">Kembali</button>
                     <button class="button button-primary" :disabled="isWorking || !apiKey.trim()">{{ isWorking ? 'Memeriksa key…' : 'Periksa dan simpan' }}</button>
                 </div>
             </form>
 
             <form v-else class="space-y-4 text-sm" @submit.prevent="tryModel">
-                <p>Key tersimpan, dan {{ models.length }} model siap dipilih. Kirim satu pesan pendek untuk memastikan kreditnya juga aktif. Ini memakai sedikit kredit.</p>
+                <p>{{ guide.name }} terhubung, dan {{ models.length }} model siap dipilih. Kirim satu pesan pendek untuk memastikan modelnya menjawab. {{ guide.usage }}</p>
                 <label class="block space-y-1">
                     <span class="font-medium">Model</span>
                     <select v-model="chosen" class="field" :disabled="isWorking" @change="answeredBy = ''">
```

- [ ] **Langkah 4: Halaman Pengaturan**

**`resources/js/Pages/Settings.vue`** (ubah)

```diff
--- a/resources/js/Pages/Settings.vue
+++ b/resources/js/Pages/Settings.vue
@@ -5,7 +5,7 @@ import ComputerAccess from '../Components/ComputerAccess.vue';
 import ConnectWizard from '../Components/ConnectWizard.vue';
 import ProviderCard from '../Components/ProviderCard.vue';
 import ProviderForm from '../Components/ProviderForm.vue';
-import { availableGuides } from '../lib/connect';
+import { availableGuides, guideButtons } from '../lib/connect';
 
 const props = defineProps({
     providers: { type: Array, required: true },
@@ -42,11 +42,16 @@ const guides = computed(() => availableGuides(props.providers));
         <section v-if="guides.length" class="flex flex-wrap items-center gap-3 rounded-xl border border-stone-200 bg-white p-5 dark:border-stone-800 dark:bg-stone-900" aria-labelledby="judul-hubungkan">
             <div class="min-w-60 flex-1">
                 <h2 id="judul-hubungkan" class="font-semibold">Pakai model online</h2>
-                <p class="text-sm text-stone-600 dark:text-stone-400">Panduan tiga langkah, dari membuat API key sampai model menjawab.</p>
+                <p class="text-sm text-stone-600 dark:text-stone-400">Panduan langkah demi langkah, dari login atau membuat API key sampai model menjawab.</p>
             </div>
-            <button v-for="guide in guides" :key="guide.driver" type="button" class="button" @click="connecting = guide">Hubungkan {{ guide.name }}</button>
+            <button v-for="guide in guideButtons(guides)" :key="guide.driver" type="button" class="button" @click="connecting = guide">Hubungkan {{ guide.button ?? guide.name }}</button>
         </section>
-        <ConnectWizard v-if="connecting" :guide="connecting" @close="connecting = null" />
+        <ConnectWizard
+            v-if="connecting"
+            :guide="connecting"
+            :key-guide="connecting.driver === 'claude-subscription' ? guides.find(({ driver }) => driver === 'anthropic') : null"
+            @close="connecting = null"
+        />
 
         <section v-if="isAdding" class="rounded-xl border border-stone-200 bg-white p-5 dark:border-stone-800 dark:bg-stone-900">
             <ProviderForm :drivers="drivers" @saved="isAdding = false" @cancel="isAdding = false" />
```

**`resources/js/Components/ProviderCard.vue`** (ubah)

```diff
--- a/resources/js/Components/ProviderCard.vue
+++ b/resources/js/Components/ProviderCard.vue
@@ -2,6 +2,7 @@
 import { router, useForm } from '@inertiajs/vue3';
 import { computed, ref } from 'vue';
 import { matches } from '../lib/search';
+import ClaudeSignIn from './ClaudeSignIn.vue';
 import LoadingModal from './LoadingModal.vue';
 import ProviderForm from './ProviderForm.vue';
 
@@ -16,9 +17,11 @@ const withModal = { ...keepPlace, showProgress: false };
 
 const isEditing = ref(false);
 const isDeleting = ref(false);
+const isSigningIn = ref(false);
 const working = ref('');
 const search = ref('');
 
+const driver = computed(() => props.drivers.find(({ value }) => value === props.provider.driver));
 const models = computed(() => props.provider.models.filter(({ model }) => matches(search.value, model)));
 
 function contact(action) {
@@ -62,11 +65,12 @@ const loading = computed(() => {
             <div class="min-w-0 flex-1">
                 <h2 class="truncate font-semibold">{{ provider.name }}</h2>
                 <p class="truncate text-sm text-stone-500">
-                    {{ provider.is_active ? '' : 'Nonaktif · ' }}{{ provider.is_local ? 'Di PC ini · ' : '' }}{{ provider.url ?? drivers.find(({ value }) => value === provider.driver).label }}
+                    {{ provider.is_active ? '' : 'Nonaktif · ' }}{{ provider.is_local ? 'Di PC ini · ' : '' }}{{ provider.url ?? driver.label }}
                 </p>
             </div>
             <button type="button" class="button" :disabled="working !== ''" @click="contact('test')">{{ working === 'test' ? 'Menguji…' : 'Tes koneksi' }}</button>
             <button type="button" class="button" :disabled="working === 'test'" @click="contact('fetch-models')">Ambil daftar model</button>
+            <button v-if="driver.uses_account" type="button" class="button" :aria-expanded="isSigningIn" @click="isSigningIn = !isSigningIn">Login</button>
             <button type="button" class="button" @click="isEditing = true">Ubah</button>
             <template v-if="isDeleting">
                 <button type="button" class="button text-red-700 dark:text-red-400" @click="router.delete(url, { preserveScroll: true })">Ya, hapus</button>
@@ -75,6 +79,8 @@ const loading = computed(() => {
             <button v-else type="button" class="button" @click="isDeleting = true">Hapus</button>
         </div>
 
+        <ClaudeSignIn v-if="isSigningIn" action="Selesai" @ready="isSigningIn = false" @cancel="isSigningIn = false" />
+
         <input v-if="provider.models.length > 10" v-model="search" type="search" class="field" placeholder="Cari model…" aria-label="Cari model" />
 
         <div v-if="provider.models.length" class="relative max-h-96 overflow-auto">
```

**`resources/js/Components/ProviderForm.vue`** (ubah)

```diff
--- a/resources/js/Components/ProviderForm.vue
+++ b/resources/js/Components/ProviderForm.vue
@@ -19,6 +19,8 @@ const form = useForm({
     is_local: props.provider?.is_local ?? true,
 });
 
+// Penyedia yang memakai akun hanya bisa dibuat lewat panduannya.
+const choices = computed(() => props.drivers.filter((option) => !option.uses_account || option.value === props.provider?.driver));
 const driver = computed(() => props.drivers.find(({ value }) => value === form.driver));
 
 function changeDriver() {
@@ -49,7 +51,7 @@ function save() {
         <label class="space-y-1 text-sm">
             <span class="font-medium">Jenis</span>
             <select v-model="form.driver" class="field" :disabled="provider !== null" @change="changeDriver">
-                <option v-for="option in drivers" :key="option.value" :value="option.value">{{ option.label }}</option>
+                <option v-for="option in choices" :key="option.value" :value="option.value">{{ option.label }}</option>
             </select>
         </label>
 
@@ -59,20 +61,20 @@ function save() {
             <span v-if="form.errors.name" class="text-red-700 dark:text-red-400">{{ form.errors.name }}</span>
         </label>
 
-        <label class="space-y-1 text-sm">
+        <label v-if="!driver.uses_account" class="space-y-1 text-sm">
             <span class="font-medium">Alamat server{{ driver.default_url ? ' (opsional)' : '' }}</span>
             <input v-model="form.url" class="field" :placeholder="driver.default_url ?? 'http://localhost:1234/v1'" @input="form.is_local = isThisComputer(form.url)" />
             <span v-if="form.errors.url" class="text-red-700 dark:text-red-400">{{ form.errors.url }}</span>
         </label>
 
-        <label class="space-y-1 text-sm">
+        <label v-if="!driver.uses_account" class="space-y-1 text-sm">
             <span class="font-medium">API key{{ driver.requires_api_key ? '' : ' (opsional)' }}</span>
             <input v-model="form.api_key" type="password" class="field" autocomplete="off" :placeholder="provider?.has_api_key ? 'Sudah diisi. Kosongkan kalau tidak diubah.' : ''" />
             <span v-if="form.errors.api_key" class="text-red-700 dark:text-red-400">{{ form.errors.api_key }}</span>
         </label>
 
         <div class="space-y-2 text-sm sm:col-span-2">
-            <label class="flex items-start gap-2">
+            <label v-if="!driver.uses_account" class="flex items-start gap-2">
                 <input v-model="form.is_local" type="checkbox" class="mt-1" />
                 <span>
                     Berjalan di PC ini
```

- [ ] **Langkah 5: Jalankan tes dan build**

```powershell
php artisan test --compact
npm test
npm run build
```

Hasil: 435 tes PHP lulus, 84 tes JavaScript lulus, dan build berhasil.

- [ ] **Langkah 6: Commit**

```powershell
git add -A -- . ':!tmp'
git -c user.name="$(git log -1 --no-merges --format=%an)" -c user.email="$(git log -1 --no-merges --format=%ae)" commit -m "feat: panduan memakai langganan Claude" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

---

## Tugas 4: Uji langsung dan kriteria selesai

**Files:**
- Modify: hanya kalau uji ini menemukan cacat. Setiap perbaikan diawali tes yang gagal.

**Interfaces:**
- Consumes: seluruh aplikasi.
- Produces: bukti untuk enam kriteria berhasil di spesifikasi.

Langkah 2 dan 3 memakai database terpisah, port terpisah, dan pesan tiruan. Keduanya memakai sedikit jatah langganan pengguna. Matikan hanya program yang dinyalakan untuk uji ini.

- [ ] **Langkah 1: Semua tes otomatis (kriteria 6)**

```powershell
php artisan test --compact
npm test
vendor\bin\pint --format agent
npm run build
git status --short
```

Hasil: 435 tes PHP lulus, 84 tes JavaScript lulus, Pint tidak mengubah apa pun, build berhasil, dan `git status` hanya menampilkan `tmp/`.

- [ ] **Langkah 2: Alur lengkap dengan Claude Code asli (kriteria 1, 3, dan 5)**

Hubungkan lewat panduan, tekan **Coba** dengan Haiku, lalu di obrolan: cari percakapan lama, simpan satu ingatan tiruan, baca satu file tiruan, ajukan satu rencana file yang dibatalkan, jalankan `Get-Date` dengan persetujuan, dan pakai satu jurus tiruan. Tekan **Stop** di tengah jawaban panjang. Setelah itu tidak ada proses `claude.exe` milik aplikasi, tidak ada file `petunjuk-*.txt`, dan tidak ada sesi baru di Claude Code. Email dan token tidak ada di database, halaman, maupun log.

- [ ] **Langkah 3: Berganti model dan pembatasan (kriteria 2 dan 4)**

Di satu percakapan, bergantian memakai model lokal dan Claude. Jawaban dari folder rahasia tidak terbawa ke Claude. Minta Claude membaca file di luar folder yang terdaftar, menjalankan perintah tanpa persetujuan, dan membuka web. Tidak ada yang terjadi di luar alat aplikasi.

- [ ] **Langkah 4: Aplikasi pengguna**

Buka `http://localhost:8000` dan `http://localhost:8000/settings`. Keduanya terbuka, **Hubungkan Claude** membuka langkah langganan, percakapan lama masih ada, dan `storage/logs/laravel.log` tidak punya kesalahan baru. Jangan menyimpan apa pun di sini.

- [ ] **Langkah 5: Laporkan, lalu minta pengguna menghubungkan langganannya**

Tulis hasil setiap kriteria apa adanya. Minta pengguna menghubungkan Claude sendiri di halaman Pengaturan. Setelah itu pakai superpowers:finishing-a-development-branch untuk menentukan cara menggabungkan cabang `tahap-7-claude-langganan`.

- [ ] **Langkah 6: Login dari aplikasi, hanya kalau pengguna mau**

Tombol **Login** baru terbukti kalau Claude Code sedang tidak login. Tanyakan dulu ke pengguna, karena mengeluarkan akunnya juga berlaku untuk Claude Code di luar aplikasi ini. Kalau tidak mau, tulis di laporan bahwa bagian ini belum diuji.
