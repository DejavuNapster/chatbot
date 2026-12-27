# Pemasang Windows (Tahap 14) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Satu file `Chatbot-Setup-<versi>.exe` yang memasang aplikasi ini di PC Windows lain, tanpa Herd, PHP, atau Node.js.

**Architecture:** Variabel `CHATBOT_DATA` memindahkan `.env`, database, dan `storage` ke luar folder program. Perintah `app:prepare` menyiapkan folder itu. `Chatbot.exe`, program C# kecil, menyalakan PHP dan nginx resmi lalu membuka jendela Edge. `installer/buat-pemasang.ps1` merakit semuanya dari commit yang sedang dipakai, dan Inno Setup membungkusnya.

**Tech Stack:** Laravel 13, PHP 8.4.29, nginx 1.30.9, SQLite, C# 5 (kompilator bawaan Windows), Inno Setup 7, Windows PowerShell 5.1, PHPUnit 12.

**Spesifikasi:** `docs/superpowers/specs/2026-12-27-pemasang-windows-design.md`

## Global Constraints

- Tanpa `CHATBOT_DATA`, aplikasi harus persis seperti sekarang. Aplikasi pengguna berjalan dari folder yang sama di `http://localhost:8000`, dan servernya tidak dimatikan.
- Tidak ada paket yang berubah dan tidak ada migrasi baru. Folder `installer` sudah disetujui pengguna.
- `.env`, database, dan API key tidak pernah masuk ke pemasang. Setiap pembuatan memeriksanya.
- `php` dan `composer` hanya tersedia di PowerShell, tidak di Git Bash. Semua perintah dijalankan dari `D:\HERD\chatbot`.
- Berkas `.ps1` hanya memakai huruf ASCII, karena Windows PowerShell 5.1 salah membaca UTF-8 tanpa BOM.
- Semua teks untuk pengguna berbahasa Indonesia. Folder `tmp` dan `installer/hasil` tidak di-commit.
- Setelah mengubah PHP, jalankan `vendor\bin\pint --dirty --format agent`.

Blok bertanda **(baru)** adalah isi lengkap berkas. Blok bertanda **(ubah)** adalah `diff` yang bisa diterapkan dengan `git apply`.

## Hal yang sudah diuji di prototipe

Seluruh kode di rencana ini sudah dijalankan di salinan terpisah, dan hasilnya sudah disetujui pengguna. Temuan yang membentuk kode, jangan dihapus walaupun terlihat berlebihan:

- **PHP memakai nama pendek 8.3, nginx memakai alamat panjang.** PHP tidak bisa memuat ekstensi dari folder berhuruf aksen, sedangkan nginx menolak nama pendek.
- **`msImplicitSignin` dan `--disable-sync`.** Tanpa keduanya, Edge masuk dengan akun Microsoft pengguna dan menyalin data penjelajahannya ke profil Chatbot.
- **Peluncur membuka halaman login dan satu halaman galat sebelum jendelanya.** Tanpa itu, beberapa proses PHP berebut membuat file tampilan yang sama. `view:cache` tidak menolong, karena nama filenya berbeda di Windows.
- **`-c php.ini`, bukan `PHPRC`.** `PHPRC` ikut diwarisi program lain yang dijalankan aplikasi, termasuk PHP milik pengguna.
- **Browser biasa dibuka lewat `explorer.exe`.** Kalau dibuka langsung, browser pengguna ikut ditutup bersama peluncur.
- **`{app}\app` hanya dihapus kalau `Chatbot.exe` ada di sana.** Pengguna bisa memilih folder yang sudah berisi folder `app` lain.

## Susunan berkas

| Berkas | Tugas |
|---|---|
| `app/Installation/DataFolder.php` | Menyiapkan folder data: `.env`, cadangan, migrasi |
| `app/Installation/PreparationFailed.php` | Kegagalan dengan pesan untuk pengguna |
| `app/Console/Commands/PrepareApp.php` | Perintah `app:prepare` |
| `installer/Chatbot.cs` | Peluncur `Chatbot.exe` |
| `installer/nginx.conf`, `installer/php.ini` | Templat pengaturan server |
| `installer/chatbot.iss`, `installer/Indonesian.isl` | Pemasang dan bahasanya |
| `installer/buat-pemasang.ps1` | Merakit dan memeriksa pemasang |

---

### Task 1: Folder data terlindungi

**Files:**
- Modify: `config/chat.php`, `app/Files/ProtectedPlaces.php`, `app/Pc/CommandRisk.php`, `app/Pc/ChildEnvironment.php`
- Test: `tests/Feature/InstalledAppTest.php`

**Interfaces:**
- Produces: `config('chat.data_folder'): ?string`, `config('chat.claude.folder')` dan `config('chat.antigravity.folder')` yang mengikuti `CHATBOT_DATA`

- [x] **Step 1: Tulis tes yang gagal**

**(baru)** `tests/Feature/InstalledAppTest.php`

````php
<?php

namespace Tests\Feature;

use App\Files\ProtectedPlaces;
use App\Pc\ChildEnvironment;
use App\Pc\CommandRisk;
use Tests\TestCase;

class InstalledAppTest extends TestCase
{
    public function test_folder_data_terlindungi_dan_tidak_diteruskan_ke_program_lain(): void
    {
        config(['chat.data_folder' => 'E:\\Data Chatbot']);

        $this->assertTrue((new ProtectedPlaces)->covers('E:\\Data Chatbot\\database.sqlite'));
        $this->assertContains(CommandRisk::Secrets, CommandRisk::among([], [], false, 'Get-Content "e:/data chatbot/database.sqlite"'));
        $this->assertFalse(ChildEnvironment::withoutAppSecrets()['CHATBOT_DATA']);
    }
}
````

- [x] **Step 2: Pastikan tesnya gagal**

Run: `php artisan test --compact tests/Feature/InstalledAppTest.php`
Expected: FAIL, 1 tes

- [x] **Step 3: Tulis kodenya**

**(ubah)**

````diff
diff --git a/app/Files/ProtectedPlaces.php b/app/Files/ProtectedPlaces.php
index 1d6f817..d952875 100644
--- a/app/Files/ProtectedPlaces.php
+++ b/app/Files/ProtectedPlaces.php
@@ -59,6 +59,7 @@ private static function onThisComputer(): array
             $roaming ? dirname($roaming) : null,
             // Folder aplikasi ini berisi database, API key, dan kunci enkripsinya.
             base_path(),
+            config('chat.data_folder'),
         ]));
     }
 }
diff --git a/app/Pc/ChildEnvironment.php b/app/Pc/ChildEnvironment.php
index 90bc4ee..cfe15e4 100644
--- a/app/Pc/ChildEnvironment.php
+++ b/app/Pc/ChildEnvironment.php
@@ -11,6 +11,7 @@ class ChildEnvironment
 {
     /**
      * Laravel menaruh isi .env di lingkungan prosesnya, termasuk kunci yang membuka API key pengguna.
+     * Folder datanya juga dibuang. Kalau tidak, aplikasi ini yang dijalankan lagi dari proyeknya akan mengubah data pengguna.
      *
      * @return array<string, false> salah berarti variabelnya dibuang
      */
@@ -18,6 +19,6 @@ public static function withoutAppSecrets(): array
     {
         $file = app()->environmentFilePath();
 
-        return is_file($file) ? array_fill_keys(array_keys(Dotenv::parse((string) file_get_contents($file))), false) : [];
+        return array_fill_keys(['CHATBOT_DATA', ...is_file($file) ? array_keys(Dotenv::parse((string) file_get_contents($file))) : []], false);
     }
 }
diff --git a/app/Pc/CommandRisk.php b/app/Pc/CommandRisk.php
index e47c8b3..9278eb7 100644
--- a/app/Pc/CommandRisk.php
+++ b/app/Pc/CommandRisk.php
@@ -57,7 +57,7 @@ public static function among(array $commands, array $members, bool $redirects, s
         return array_values(array_filter(self::cases(), fn (self $risk): bool => match (true) {
             $risk === self::Hidden && in_array(null, $names, true),
             $risk === self::ChangeFiles && $redirects => true,
-            $risk === self::Secrets => preg_match(self::SECRETS, $text) === 1 || Str::contains(str_replace('/', '\\', $text), base_path(), ignoreCase: true),
+            $risk === self::Secrets => preg_match(self::SECRETS, $text) === 1 || Str::contains(str_replace('/', '\\', $text), array_filter([base_path(), config('chat.data_folder')]), ignoreCase: true),
             default => array_any($names, fn (?string $name): bool => $name !== null && Str::is($risk->names(), $name) && ! Str::is($risk->exceptions(), $name))
                 || array_any($members, fn (string $member): bool => Str::is($risk->members(), $member)),
         }));
diff --git a/config/chat.php b/config/chat.php
index dc71a3e..a07a6ff 100644
--- a/config/chat.php
+++ b/config/chat.php
@@ -1,7 +1,13 @@
 <?php
 
+$data = env('CHATBOT_DATA');
+
 return [
 
+    // Folder data aplikasi hasil pemasangan, dari Chatbot.exe. Kosong kalau dijalankan dari proyeknya.
+    // Alamatnya bisa memakai nama pendek 8.3, sedangkan pengguna dan model menulis nama panjangnya.
+    'data_folder' => $data ? (realpath($data) ?: $data) : null,
+
     // Nama host yang boleh membuka aplikasi. Selain ini ditolak.
     'hosts' => ['chatbot.test', 'localhost', '127.0.0.1'],
 
@@ -95,14 +101,14 @@
     // Claude Code, untuk memakai langganan Claude. Kalau kosong, programnya dicari dan foldernya ditentukan sendiri.
     'claude' => [
         'command' => null,
-        'folder' => null,
+        'folder' => $data ? $data.DIRECTORY_SEPARATOR.'claude' : null,
         'login_seconds' => 300,
     ],
 
     // Antigravity CLI, untuk memakai langganan Gemini. Kalau kosong, programnya dicari dan foldernya ditentukan sendiri.
     'antigravity' => [
         'command' => null,
-        'folder' => null,
+        'folder' => $data ? $data.DIRECTORY_SEPARATOR.'antigravity' : null,
         'data_folder' => null,
         'login_seconds' => 300,
     ],
````

- [x] **Step 4: Pastikan tesnya lolos**

Run: `php artisan test --compact tests/Feature/InstalledAppTest.php`
Expected: PASS, 1 tes

- [x] **Step 5: Commit**

```bash
git add -A -- . ':!tmp'
git commit -m "feat: lindungi folder data aplikasi hasil pemasangan" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

### Task 2: Menyiapkan folder data

**Files:**
- Create: `app/Installation/DataFolder.php`, `app/Installation/PreparationFailed.php`, `app/Console/Commands/PrepareApp.php`
- Modify: `bootstrap/app.php`, `config/database.php`, `config/app.php`
- Test: `tests/Feature/InstalledAppTest.php`

**Interfaces:**
- Consumes: `config('chat.data_folder')`, `ChildEnvironment::withoutAppSecrets()`
- Produces: `DataFolder::prepare(string $folder, string $timezone): void` (melempar `PreparationFailed`), perintah `app:prepare --timezone=<nama>` (kode keluar 0 atau 1, pesannya di keluaran), `config('app.version')`

- [x] **Step 1: Tulis tes yang gagal**

**(baru)** `tests/Feature/InstalledAppTest.php`, menggantikan isi dari Task 1

````php
<?php

namespace Tests\Feature;

use App\Files\ProtectedPlaces;
use App\Installation\DataFolder;
use App\Installation\PreparationFailed;
use App\Pc\ChildEnvironment;
use App\Pc\CommandRisk;
use Dotenv\Dotenv;
use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InstalledAppTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'chatbot-terpasang-'.uniqid();
        config([
            'database.connections.terpasang' => [...config('database.connections.sqlite'), 'database' => $this->folder.'\\database.sqlite'],
        ]);
    }

    protected function tearDown(): void
    {
        DB::purge('terpasang');
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_semua_data_berada_di_folder_data(): void
    {
        $result = $this->artisanInFolder('app:prepare', '--timezone=Asia/Makassar');

        $this->assertTrue($result->successful(), $result->output().$result->errorOutput());
        $env = Dotenv::parse((string) file_get_contents($this->folder.'\\.env'));
        $this->assertSame(['production', 'false', 'Asia/Makassar'], [$env['APP_ENV'], $env['APP_DEBUG'], $env['APP_TIMEZONE']]);
        $this->assertSame(32, strlen((string) base64_decode(substr($env['APP_KEY'], 7), true)));
        $this->assertFileExists($this->folder.'\\storage\\framework\\views');
        $this->assertTrue(Schema::connection('terpasang')->hasTable('skill_files'));

        $config = $this->artisanInFolder('tinker', '--execute', 'echo json_encode([config("database.connections.sqlite.database"), storage_path(), config("chat.claude.folder"), config("chat.antigravity.folder"), config("app.timezone"), config("session.cookie"), config("app.key") === "'.$env['APP_KEY'].'"]);');
        $this->assertSame([
            $this->folder.'\\database.sqlite', $this->folder.'\\storage', $this->folder.'\\claude', $this->folder.'\\antigravity', 'Asia/Makassar', 'chatbot-terpasang', true,
        ], json_decode($config->output(), true), $config->output().$config->errorOutput());
    }

    public function test_folder_data_dikenali_dari_nama_pendeknya(): void
    {
        File::ensureDirectoryExists($this->folder);
        $long = $this->folder;
        $this->folder = trim(Process::run('for %I in ("'.$long.'") do @echo %~sI')->output());

        if ($this->folder === $long) {
            $this->markTestSkipped('Drive ini tidak membuat nama pendek 8.3.');
        }

        $this->assertSame($long, trim($this->artisanInFolder('tinker', '--execute', 'echo config("chat.data_folder");')->output()));
    }

    public function test_menyiapkan_lagi_tidak_mengubah_apa_pun(): void
    {
        $this->prepare();
        $env = file_get_contents($this->folder.'\\.env');
        DB::connection('terpasang')->table('settings')->insert(['key' => 'uji', 'value' => '"tetap"']);

        $this->prepare('Asia/Jayapura');

        $this->assertSame($env, file_get_contents($this->folder.'\\.env'));
        $this->assertSame('"tetap"', DB::connection('terpasang')->table('settings')->where('key', 'uji')->value('value'));
        $this->assertSame([], File::glob($this->folder.'\\cadangan\\*'));
    }

    public function test_database_dicadangkan_sebelum_diperbarui(): void
    {
        $this->prepare();
        DB::connection('terpasang')->table('settings')->insert(['key' => 'uji', 'value' => '"lama"']);

        foreach (range(1, 6) as $number) {
            $this->addMigration("2099_01_0{$number}_000000_tambah_uji_{$number}", "Schema::create('uji_{$number}', fn (\$table) => \$table->id());");
            $this->travel(1)->minutes();
            $this->prepare();
        }

        $backups = File::glob($this->folder.'\\cadangan\\*.sqlite');
        $this->assertCount(5, $backups);
        config(['database.connections.cadangan' => [...config('database.connections.sqlite'), 'database' => end($backups)]]);
        $this->assertSame('"lama"', DB::connection('cadangan')->table('settings')->where('key', 'uji')->value('value'));
        $this->assertSame([true, false], [Schema::connection('cadangan')->hasTable('uji_5'), Schema::connection('cadangan')->hasTable('uji_6')]);
        DB::purge('cadangan');
    }

    public function test_database_kembali_seperti_semula_kalau_gagal_diperbarui(): void
    {
        $this->prepare();
        $this->addMigration('2099_01_01_000000_berhasil', "Schema::create('uji_berhasil', fn (\$table) => \$table->id());");
        $this->addMigration('2099_01_02_000000_gagal', "throw new RuntimeException('Sengaja gagal.');");

        try {
            $this->prepare();
            $this->fail('Seharusnya gagal.');
        } catch (PreparationFailed $exception) {
            $this->assertStringContainsString('Data Anda dikembalikan seperti semula', $exception->getMessage());
        }

        $this->assertFalse(Schema::connection('terpasang')->hasTable('uji_berhasil'));
        $this->assertTrue(Schema::connection('terpasang')->hasTable('settings'));
    }

    public function test_data_yang_tidak_cocok_ditolak_tanpa_diubah(): void
    {
        $this->prepare();
        DB::connection('terpasang')->table('migrations')->insert(['migration' => '2099_12_31_000000_dari_versi_baru', 'batch' => 9]);
        $this->assertPreparationFails('dibuat oleh versi Chatbot yang lebih baru');

        DB::connection('terpasang')->table('migrations')->where('batch', 9)->delete();
        File::delete($this->folder.'\\.env');
        $this->assertPreparationFails('File .env di folder data hilang');
        $this->assertFileDoesNotExist($this->folder.'\\.env');
    }

    public function test_folder_data_terlindungi_dan_tidak_diteruskan_ke_program_lain(): void
    {
        config(['chat.data_folder' => 'E:\\Data Chatbot']);

        $this->assertTrue((new ProtectedPlaces)->covers('E:\\Data Chatbot\\database.sqlite'));
        $this->assertContains(CommandRisk::Secrets, CommandRisk::among([], [], false, 'Get-Content "e:/data chatbot/database.sqlite"'));
        $this->assertFalse(ChildEnvironment::withoutAppSecrets()['CHATBOT_DATA']);
    }

    /** Seperti dijalankan Chatbot.exe: proses sendiri, tanpa pengaturan dari phpunit.xml dan .env proyek ini. */
    private function artisanInFolder(string ...$arguments): ProcessResult
    {
        return Process::path(base_path())->env([
            ...ChildEnvironment::withoutAppSecrets(),
            ...array_fill_keys(['APP_ENV', 'APP_TIMEZONE', 'DB_CONNECTION', 'DB_DATABASE', 'DB_URL', 'CACHE_STORE', 'SESSION_DRIVER'], false),
            'CHATBOT_DATA' => $this->folder,
        ])->run([PHP_BINARY, 'artisan', ...$arguments]);
    }

    private function prepare(string $timezone = 'Asia/Makassar'): void
    {
        config(['database.default' => 'terpasang']);

        try {
            app(DataFolder::class)->prepare($this->folder, $timezone);
        } finally {
            config(['database.default' => 'sqlite']);
        }
    }

    private function assertPreparationFails(string $message): void
    {
        try {
            $this->prepare();
            $this->fail('Seharusnya ditolak.');
        } catch (PreparationFailed $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());
        }
    }

    private function addMigration(string $name, string $code): void
    {
        $folder = $this->folder.'-migrasi';
        File::ensureDirectoryExists($folder);
        $this->beforeApplicationDestroyed(fn () => File::deleteDirectory($folder));
        File::put("{$folder}/{$name}.php", "<?php\n\nuse Illuminate\\Database\\Migrations\\Migration;\nuse Illuminate\\Support\\Facades\\Schema;\n\nreturn new class extends Migration\n{\n    public function up(): void\n    {\n        {$code}\n    }\n};\n");
        app('migrator')->path($folder);
    }
}
````

- [x] **Step 2: Pastikan tesnya gagal**

Run: `php artisan test --compact tests/Feature/InstalledAppTest.php`
Expected: FAIL, karena `DataFolder` dan `app:prepare` belum ada

- [x] **Step 3: Tulis kodenya**

**(ubah)**

````diff
diff --git a/bootstrap/app.php b/bootstrap/app.php
index 2738dc9..bac755f 100644
--- a/bootstrap/app.php
+++ b/bootstrap/app.php
@@ -8,7 +8,7 @@
 use Illuminate\Foundation\Configuration\Middleware;
 use Illuminate\Http\Request;
 
-return Application::configure(basePath: dirname(__DIR__))
+$app = Application::configure(basePath: dirname(__DIR__))
     ->withRouting(
         web: __DIR__.'/../routes/web.php',
         commands: __DIR__.'/../routes/console.php',
@@ -29,3 +29,10 @@
             fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
         );
     })->create();
+
+// Aplikasi hasil pemasangan menyimpan datanya di luar folder program.
+if ($data = getenv('CHATBOT_DATA')) {
+    $app->useEnvironmentPath($data)->useStoragePath($data.DIRECTORY_SEPARATOR.'storage');
+}
+
+return $app;
diff --git a/config/app.php b/config/app.php
index 4b58864..9079da0 100644
--- a/config/app.php
+++ b/config/app.php
@@ -15,6 +15,9 @@
 
     'name' => env('APP_NAME', 'ChatBot'),
 
+    // Nomor versi pemasang Windows.
+    'version' => '1.0.0',
+
     /*
     |--------------------------------------------------------------------------
     | Application Environment
diff --git a/config/database.php b/config/database.php
index 53c3b3d..9b7aa65 100644
--- a/config/database.php
+++ b/config/database.php
@@ -35,7 +35,7 @@
         'sqlite' => [
             'driver' => 'sqlite',
             'url' => env('DB_URL'),
-            'database' => env('DB_DATABASE', database_path('database.sqlite')),
+            'database' => env('DB_DATABASE', ($data = env('CHATBOT_DATA')) ? $data.DIRECTORY_SEPARATOR.'database.sqlite' : database_path('database.sqlite')),
             'prefix' => '',
             'foreign_key_constraints' => env('DB_FOREIGN_KEYS', true),
             'busy_timeout' => null,
````

**(baru)** `app/Installation/PreparationFailed.php`

````php
<?php

namespace App\Installation;

use RuntimeException;

/**
 * Folder datanya tidak bisa disiapkan. Pesannya untuk pengguna, dan ditampilkan Chatbot.exe.
 */
class PreparationFailed extends RuntimeException {}
````

**(baru)** `app/Installation/DataFolder.php`

````php
<?php

namespace App\Installation;

use Illuminate\Database\Migrations\Migrator;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Throwable;

/**
 * Data aplikasi hasil pemasangan. Letaknya di luar folder program, supaya memasang versi baru tidak menyentuhnya.
 */
class DataFolder
{
    private const FOLDERS = ['cadangan', 'storage/app/private', 'storage/framework/cache/data', 'storage/framework/sessions', 'storage/framework/views', 'storage/logs'];

    private const MAX_BACKUPS = 5;

    public function __construct(private readonly Migrator $migrator) {}

    /**
     * Siapkan folder datanya sebelum server menyala. Aman dijalankan berulang kali.
     *
     * @throws PreparationFailed
     */
    public function prepare(string $folder, string $timezone): void
    {
        foreach (self::FOLDERS as $name) {
            File::ensureDirectoryExists("{$folder}/{$name}");
        }

        $database = (string) DB::connection()->getDatabaseName();
        $isNew = ! is_file($database) || filesize($database) === 0;

        if (! is_file("{$folder}/.env")) {
            // Kunci baru membuat semua API key yang tersimpan tidak bisa dibuka lagi.
            throw_unless($isNew, PreparationFailed::class, "File .env di folder data hilang, sedangkan databasenya masih ada. Kembalikan file itu ke {$folder}, lalu coba lagi.");

            $this->writeSettings("{$folder}/.env", $timezone);
        }

        if ($isNew) {
            File::put($database, '');
        }

        $this->update($database, $isNew ? null : "{$folder}/cadangan");
    }

    /**
     * @param  ?string  $backups  kosong berarti belum ada data yang perlu dicadangkan
     */
    private function update(string $database, ?string $backups): void
    {
        $paths = [database_path('migrations'), ...$this->migrator->paths()];
        $known = array_keys($this->migrator->getMigrationFiles($paths));
        $ran = $this->migrator->repositoryExists() ? $this->migrator->getRepository()->getRan() : [];

        if (array_diff($ran, $known) !== []) {
            throw new PreparationFailed('Data Anda dibuat oleh versi Chatbot yang lebih baru. Pasang versi terbaru, lalu coba lagi.');
        }

        if (array_diff($known, $ran) === []) {
            return;
        }

        $backup = $backups === null ? null : $this->backUp($backups);

        try {
            if (! $this->migrator->repositoryExists()) {
                $this->migrator->getRepository()->createRepository();
            }

            $this->migrator->run($paths);
        } catch (Throwable $exception) {
            report($exception);
            DB::purge();
            // Sisa catatan sementara SQLite dari database yang gagal tidak boleh tercampur dengan salinannya.
            File::delete(["{$database}-wal", "{$database}-shm", "{$database}-journal"]);
            $backup === null ? File::put($database, '') : File::copy($backup, $database);

            throw new PreparationFailed('Database gagal diperbarui. Data Anda dikembalikan seperti semula.', previous: $exception);
        }
    }

    private function backUp(string $folder): string
    {
        $file = $folder.'/database-'.now()->format('Y-m-d-His').'.sqlite';
        File::delete($file);
        DB::statement('VACUUM INTO ?', [$file]);

        $files = File::glob("{$folder}/database-*.sqlite");
        sort($files);
        File::delete(array_slice($files, 0, -self::MAX_BACKUPS));

        return $file;
    }

    private function writeSettings(string $file, string $timezone): void
    {
        $settings = [
            'APP_NAME' => 'Chatbot',
            'APP_ENV' => 'production',
            'APP_KEY' => 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher'))),
            'APP_DEBUG' => 'false',
            'APP_URL' => 'http://localhost',
            'APP_TIMEZONE' => in_array($timezone, timezone_identifiers_list(), true) ? $timezone : 'UTC',
            'LOG_CHANNEL' => 'daily',
            'DB_CONNECTION' => 'sqlite',
            'SESSION_DRIVER' => 'database',
            'SESSION_LIFETIME' => '43200',
            // Browser memakai cookie yang sama untuk semua port, dan jalankan.bat juga berjalan di localhost.
            'SESSION_COOKIE' => 'chatbot-terpasang',
            'CACHE_STORE' => 'database',
            'QUEUE_CONNECTION' => 'database',
            'MAIL_MAILER' => 'log',
        ];

        // Ditulis utuh dulu, supaya PC yang mati di tengahnya tidak meninggalkan kunci yang terpotong.
        File::replace($file, implode("\n", array_map(fn (string $name, string $value): string => "{$name}={$value}", array_keys($settings), $settings))."\n");
    }
}
````

**(baru)** `app/Console/Commands/PrepareApp.php`

````php
<?php

namespace App\Console\Commands;

use App\Installation\DataFolder;
use App\Installation\PreparationFailed;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:prepare {--timezone=UTC : Zona waktu Windows, dipakai saat pertama kali}')]
#[Description('Siapkan folder data aplikasi hasil pemasangan. Dijalankan Chatbot.exe sebelum server menyala.')]
class PrepareApp extends Command
{
    public function handle(DataFolder $data): int
    {
        $folder = config('chat.data_folder');

        if (! is_string($folder)) {
            $this->line('Perintah ini hanya untuk aplikasi hasil pemasangan.');

            return self::FAILURE;
        }

        try {
            $data->prepare($folder, (string) $this->option('timezone'));
        } catch (PreparationFailed $exception) {
            $this->line($exception->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
````

- [x] **Step 4: Pastikan tesnya lolos**

Run: `php artisan test --compact tests/Feature/InstalledAppTest.php`
Expected: PASS, 7 tes

- [x] **Step 5: Commit**

```bash
git add -A -- . ':!tmp'
git commit -m "feat: siapkan folder data aplikasi hasil pemasangan" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

### Task 3: Peluncur dan pemasang

**Files:**
- Create: `installer/Chatbot.cs`, `installer/nginx.conf`, `installer/php.ini`, `installer/chatbot.iss`, `installer/Indonesian.isl`, `installer/buat-pemasang.ps1`
- Modify: `public/favicon.ico` (selama ini kosong), `.gitignore`

**Interfaces:**
- Consumes: `app:prepare`, `account:reset`, `config('app.version')`
- Produces: `installer/hasil/Chatbot-Setup-<versi>.exe`

- [x] **Step 1: Buat lambangnya**

Simpan gambar ini sebagai `ikon.svg` di luar proyek:

````xml
<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 32 32" width="256" height="256"><path d="M9 3h14a6 6 0 0 1 6 6v9a6 6 0 0 1-6 6h-8.5L8 29.5V24a6 6 0 0 1-5-6V9a6 6 0 0 1 6-6Z" fill="#00786f"/><path d="M16 7.5c.5 4 2 5.5 6 6-4 .5-5.5 2-6 6-.5-4-2-5.5-6-6 4-.5 5.5-2 6-6Z" fill="#fff"/></svg>
````

Run: `magick -background none -density 384 ikon.svg -define icon:auto-resize=256,64,48,40,32,24,20,16 public/favicon.ico`

- [x] **Step 2: Unduh terjemahan Inno Setup**

Simpan `Indonesian.isl` dari kumpulan terjemahan Inno Setup di `https://jrsoftware.org/files/istrans/` sebagai `installer/Indonesian.isl`, dengan akhir baris LF. Terjemahan ini dibuat sukarelawan, bukan bagian resmi Inno Setup.

- [x] **Step 3: Tulis berkas pemasangnya**

**(ubah)**

````diff
diff --git a/.gitignore b/.gitignore
index e34bf0b..00359c3 100644
--- a/.gitignore
+++ b/.gitignore
@@ -27,3 +27,6 @@ Homestead.yaml
 Thumbs.db
 /.agents
 /.factory
+
+# Unduhan dan hasil dari installer/buat-pemasang.ps1
+/installer/hasil
````

**(baru)** `installer/Chatbot.cs`

````csharp
using System;
using System.Collections.Generic;
using System.Diagnostics;
using System.Drawing;
using System.IO;
using System.Linq;
using System.Net;
using System.Net.NetworkInformation;
using System.Net.Sockets;
using System.Runtime.InteropServices;
using System.Text;
using System.Text.RegularExpressions;
using System.Threading;
using System.Windows.Forms;
using Microsoft.Win32;

/// <summary>Pesannya untuk pengguna.</summary>
class Failure : Exception
{
    public Failure(string message) : base(message) { }
}

/// <summary>
/// Chatbot.exe: menyiapkan folder data, menyalakan PHP dan nginx, lalu membuka jendelanya.
/// Dibuat oleh buat-pemasang.ps1 dengan kompilator bawaan Windows, jadi hanya memakai C# 5.
/// </summary>
static class Program
{
    [STAThread]
    static int Main(string[] arguments)
    {
        Native.SetProcessDPIAware();
        Application.EnableVisualStyles();

        if (arguments.Contains("--reset-password"))
        {
            return ResetPassword();
        }

        bool isFirst;

        // chatbot.iss memakai nama ini untuk mengetahui bahwa Chatbot sedang berjalan.
        using (var running = new Mutex(true, "ChatbotTerpasang", out isFirst))
        using (var open = new EventWaitHandle(false, EventResetMode.AutoReset, "ChatbotTerpasang-Buka"))
        {
            if (!isFirst)
            {
                // Tanpa izin ini, Windows tidak membolehkan proses pertama memunculkan jendelanya ke depan.
                Native.AllowSetForegroundWindow(-1);
                open.Set();

                return 0;
            }

            Native.StopChildrenWithThisProcess();
            Application.Run(new StatusWindow(new Server(), open));
            GC.KeepAlive(running);
        }

        return 0;
    }

    static int ResetPassword()
    {
        Native.AllocConsole();
        Native.SetConsoleOutputCP(65001);
        Console.Title = "Atur ulang sandi Chatbot";

        try
        {
            var server = new Server();

            if (!server.HasData)
            {
                Console.WriteLine("Belum ada data Chatbot di PC ini. Buka Chatbot dulu.");
            }
            else
            {
                server.WriteSettings(0, 0);
                using (var process = server.Php("artisan account:reset", false))
                {
                    process.WaitForExit();
                }
            }
        }
        catch (Exception exception)
        {
            Console.WriteLine(exception.Message);
        }

        Console.WriteLine();
        Console.WriteLine("Tekan sembarang tombol untuk menutup jendela ini.");
        Console.ReadKey(true);

        return 0;
    }
}

/// <summary>PHP dan nginx, beserta folder datanya.</summary>
class Server
{
    const int FirstWebPort = 8770;
    const int FirstPhpPort = 9170;
    const int PortCount = 20;
    const int MissingLibrary = unchecked((int)0xC0000135);

    readonly string longProgram;
    readonly string program;
    readonly string data;
    readonly List<Process> processes = new List<Process>();
    int phpPort;

    public string Url { get; private set; }

    public Server()
    {
        longProgram = AppDomain.CurrentDomain.BaseDirectory.TrimEnd('\\');
        program = SafePath(longProgram);
        var folder = Environment.GetEnvironmentVariable("CHATBOT_DATA");

        if (string.IsNullOrEmpty(folder))
        {
            folder = Path.Combine(Environment.GetFolderPath(Environment.SpecialFolder.LocalApplicationData), "Chatbot", "data");
        }

        Directory.CreateDirectory(folder);
        data = SafePath(folder);
    }

    public bool HasData
    {
        get { return File.Exists(data + @"\.env"); }
    }

    public string WindowProfile
    {
        get { return data + @"\jendela"; }
    }

    public string LogFolder
    {
        get { return data + @"\server\logs"; }
    }

    public bool HasStopped
    {
        get { return processes.Any(process => process.HasExited); }
    }

    /// <summary>
    /// Benar selama PHP masih mengerjakan permintaan. CloseWait berarti jendelanya sudah ditutup, tetapi pekerjaannya belum selesai.
    /// </summary>
    public bool IsBusy
    {
        get
        {
            return IPGlobalProperties.GetIPGlobalProperties().GetActiveTcpConnections().Any(connection =>
                connection.LocalEndPoint.Port == phpPort
                && (connection.State == TcpState.Established || connection.State == TcpState.CloseWait));
        }
    }

    public void Start(Func<bool> isCancelled)
    {
        var webPort = FreePort(FirstWebPort);
        phpPort = FreePort(FirstPhpPort);
        Url = "http://127.0.0.1:" + webPort;

        WriteSettings(webPort, phpPort);
        Prepare();

        if (isCancelled())
        {
            return;
        }

        processes.Add(Run(program + @"\php\php-cgi.exe", "-c \"" + data + "\\server\\php.ini\" -b 127.0.0.1:" + phpPort, program + @"\app", true));
        processes.Add(Run(program + @"\nginx\nginx.exe", "-p ./ -c nginx.conf", data + @"\server", true));
        WaitUntilReady(isCancelled);
    }

    public void Stop()
    {
        foreach (var process in processes.Where(process => !process.HasExited))
        {
            try
            {
                process.Kill();
                process.WaitForExit(5000);
            }
            catch (InvalidOperationException) { }
            catch (System.ComponentModel.Win32Exception) { }
        }
    }

    public Process Php(string arguments, bool hidden)
    {
        return Run(program + @"\php\php.exe", "-c \"" + data + "\\server\\php.ini\" " + arguments, program + @"\app", hidden);
    }

    public void WriteSettings(int webPort, int phpPort)
    {
        Directory.CreateDirectory(data + @"\server\temp");
        Directory.CreateDirectory(LogFolder);

        foreach (var log in new DirectoryInfo(LogFolder).GetFiles("*.log").Where(log => log.Length > 5 * 1024 * 1024))
        {
            log.Delete();
        }

        foreach (var name in new[] { "nginx.conf", "php.ini" })
        {
            var text = File.ReadAllText(program + @"\server\" + name)
                .Replace("{LONG_PROGRAM}", ForSettings(longProgram, name))
                .Replace("{PROGRAM}", ForSettings(program, name))
                .Replace("{DATA}", ForSettings(data, name))
                .Replace("{WEB_PORT}", webPort.ToString())
                .Replace("{PHP_PORT}", phpPort.ToString());

            File.WriteAllText(data + @"\server\" + name, text, new UTF8Encoding(false));
        }
    }

    /// <summary>Alamat di nginx.conf diapit tanda kutip satu, yang juga boleh ada di nama folder Windows.</summary>
    static string ForSettings(string path, string name)
    {
        path = path.Replace('\\', '/');

        return name == "nginx.conf" ? path.Replace("'", "\\'") : path;
    }

    void Prepare()
    {
        using (var process = Php("artisan app:prepare --no-ansi --timezone=" + Native.TimeZone(), true))
        {
            var errors = new StringBuilder();
            process.ErrorDataReceived += (sender, line) => errors.AppendLine(line.Data);
            process.BeginErrorReadLine();
            var output = process.StandardOutput.ReadToEnd();
            process.WaitForExit();

            if (process.ExitCode == MissingLibrary)
            {
                throw new Failure("Microsoft Visual C++ Redistributable tidak ditemukan. Jalankan lagi pemasang Chatbot.");
            }

            if (process.ExitCode != 0)
            {
                var message = (output + errors).Trim();
                throw new Failure(message == "" ? "Folder data gagal disiapkan." : message.Substring(0, Math.Min(message.Length, 700)));
            }
        }
    }

    void WaitUntilReady(Func<bool> isCancelled)
    {
        var watch = Stopwatch.StartNew();
        HttpStatusCode? status;

        while ((status = StatusOf(Url)) == null)
        {
            if (isCancelled())
            {
                return;
            }

            if (HasStopped || watch.Elapsed.TotalSeconds > 90)
            {
                throw new Failure("Servernya tidak bisa dinyalakan.");
            }

            Thread.Sleep(200);
        }

        if (status != HttpStatusCode.OK)
        {
            throw new Failure("Halamannya gagal dibuka (kode " + (int)status + ").");
        }

        // Laravel membuat file tampilan saat pertama dipakai. Kalau jendelanya yang pertama membukanya, beberapa proses PHP
        // berebut membuat file yang sama dan halamannya gagal. Halaman galat memakai tampilan lain, jadi dibuka juga.
        StatusOf(Url + "/halaman-yang-tidak-ada");
    }

    /// <returns>Kosong kalau servernya belum menjawab.</returns>
    static HttpStatusCode? StatusOf(string url)
    {
        try
        {
            var request = (HttpWebRequest)WebRequest.Create(url);
            request.Proxy = null;
            request.Timeout = 30000;

            using (var response = (HttpWebResponse)request.GetResponse())
            {
                return response.StatusCode;
            }
        }
        catch (WebException exception)
        {
            var response = exception.Response as HttpWebResponse;

            return response == null ? (HttpStatusCode?)null : response.StatusCode;
        }
    }

    Process Run(string file, string arguments, string folder, bool hidden)
    {
        if (!File.Exists(file))
        {
            throw new Failure("File program tidak ditemukan: " + file + ". Pasang ulang Chatbot.");
        }

        var capture = hidden && file.EndsWith("php.exe");
        var start = new ProcessStartInfo(file, arguments)
        {
            WorkingDirectory = folder,
            UseShellExecute = false,
            CreateNoWindow = hidden,
            RedirectStandardOutput = capture,
            RedirectStandardError = capture,
        };

        if (capture)
        {
            start.StandardOutputEncoding = start.StandardErrorEncoding = Encoding.UTF8;
        }

        start.EnvironmentVariables["CHATBOT_DATA"] = data;
        start.EnvironmentVariables.Remove("PHPRC");
        start.EnvironmentVariables.Remove("PHP_INI_SCAN_DIR");
        // Beberapa proses PHP sekaligus, supaya tombol Stop tetap dilayani selama jawaban sedang dikirim.
        start.EnvironmentVariables["PHP_FCGI_CHILDREN"] = "4";
        start.EnvironmentVariables["PHP_FCGI_MAX_REQUESTS"] = "0";

        return Process.Start(start);
    }

    static int FreePort(int first)
    {
        for (var port = first; port < first + PortCount; port++)
        {
            var listener = new TcpListener(IPAddress.Loopback, port) { ExclusiveAddressUse = true };

            try
            {
                listener.Start();
                listener.Stop();

                return port;
            }
            catch (SocketException) { }
        }

        throw new Failure("Port " + first + " sampai " + (first + PortCount - 1) + " semuanya dipakai program lain.");
    }

    /// <summary>
    /// PHP untuk Windows tidak bisa memuat ekstensinya dari folder dengan huruf di luar ASCII. Nama pendek 8.3 menghindarinya.
    /// </summary>
    static string SafePath(string path)
    {
        if (path.All(letter => letter < 128))
        {
            return path;
        }

        var result = new StringBuilder(1024);
        Native.GetShortPathName(path, result, result.Capacity);
        var shortPath = result.ToString();

        if (shortPath == "" || shortPath.Any(letter => letter >= 128))
        {
            throw new Failure("Folder " + path + " memuat huruf yang tidak didukung PHP. Pakai folder yang namanya hanya huruf Latin tanpa aksen.");
        }

        return shortPath;
    }
}

/// <summary>Jendela kecil selama Chatbot disiapkan, atau selama pekerjaan terakhirnya diselesaikan.</summary>
class StatusWindow : Form
{
    const int MaxMinutesToFinish = 10;

    readonly Server server;
    readonly EventWaitHandle open;
    readonly Label text = new Label { AutoSize = false, Dock = DockStyle.Fill, TextAlign = ContentAlignment.MiddleLeft };
    readonly ProgressBar progress = new ProgressBar { Style = ProgressBarStyle.Marquee, Dock = DockStyle.Fill };
    readonly Button stop = new Button { Text = "Hentikan sekarang", AutoSize = true, Anchor = AnchorStyles.Right };
    volatile bool isStopping;
    bool isFinished;

    public StatusWindow(Server server, EventWaitHandle open)
    {
        this.server = server;
        this.open = open;

        AutoScaleMode = AutoScaleMode.Dpi;
        AutoScaleDimensions = new SizeF(96, 96);
        Font = new Font("Segoe UI", 10);
        Text = "Chatbot";
        Icon = Icon.ExtractAssociatedIcon(Application.ExecutablePath);
        BackColor = Color.White;
        FormBorderStyle = FormBorderStyle.FixedSingle;
        MaximizeBox = MinimizeBox = false;
        StartPosition = FormStartPosition.CenterScreen;
        ClientSize = new Size(400, 150);

        var layout = new TableLayoutPanel { Dock = DockStyle.Fill, Padding = new Padding(20, 14, 20, 14), RowCount = 3 };
        layout.RowStyles.Add(new RowStyle(SizeType.Percent, 100));
        layout.RowStyles.Add(new RowStyle(SizeType.Absolute, 10));
        layout.RowStyles.Add(new RowStyle(SizeType.AutoSize));
        // Barisnya disebutkan, supaya tidak bergeser saat salah satunya disembunyikan.
        layout.Controls.Add(text, 0, 0);
        layout.Controls.Add(progress, 0, 1);
        layout.Controls.Add(stop, 0, 2);
        Controls.Add(layout);

        stop.Click += (sender, e) => Close();
        ShowStatus("Menyiapkan Chatbot…", false, true);
        Shown += (sender, e) => new Thread(Work) { IsBackground = true }.Start();
        FormClosing += (sender, e) =>
        {
            // Menutup jendela ini hanya meminta berhenti. Servernya dimatikan dulu di Work().
            isStopping = true;
            e.Cancel = !isFinished && e.CloseReason == CloseReason.UserClosing;
        };
    }

    void Work()
    {
        string problem = null;

        try
        {
            server.Start(() => isStopping);

            if (!isStopping)
            {
                UseWindow(EdgePath());
            }
        }
        catch (Exception exception)
        {
            problem = exception is Failure ? exception.Message : exception.ToString();
        }

        server.Stop();
        Invoke((Action)(() =>
        {
            if (problem != null)
            {
                Hide();
                MessageBox.Show("Chatbot tidak bisa dijalankan.\n\n" + problem + "\n\nCatatannya ada di " + server.LogFolder, "Chatbot", MessageBoxButtons.OK, MessageBoxIcon.Error);
            }

            isFinished = true;
            Close();
        }));
    }

    /// <summary>Selesai setelah jendelanya ditutup dan tidak ada lagi yang sedang dikerjakan.</summary>
    void UseWindow(string edge)
    {
        var window = Open(edge);
        Stopwatch closed = null;

        if (edge == null)
        {
            ShowStatus("Chatbot terbuka di browser Anda.\nTutup jendela ini untuk menghentikannya.", true, false);
        }
        else
        {
            HideStatus();
        }

        while (!isStopping)
        {
            if (server.HasStopped)
            {
                throw new Failure("Servernya berhenti sendiri. Buka lagi Chatbot.");
            }

            if (open.WaitOne(300) && !BringToFront(window))
            {
                if (window != null)
                {
                    // Edge yang sedang menutup tidak bisa membuka jendela baru.
                    window.WaitForExit(10000);
                    HideStatus();
                }

                window = Open(edge);
                closed = null;
            }

            if (window == null || !window.HasExited)
            {
                continue;
            }

            closed = closed ?? Stopwatch.StartNew();

            if (!server.IsBusy || closed.Elapsed.TotalMinutes > MaxMinutesToFinish)
            {
                return;
            }

            if (closed.Elapsed.TotalSeconds > 3)
            {
                ShowStatus("Chatbot menyelesaikan pekerjaan terakhirnya, lalu berhenti sendiri.", true, true);
            }
        }
    }

    /// <returns>Kosong kalau dibuka di browser biasa, karena penutupannya tidak bisa diketahui.</returns>
    Process Open(string edge)
    {
        if (edge == null)
        {
            // Lewat Explorer, supaya browsernya tidak ikut tertutup bersama program ini.
            Process.Start(new ProcessStartInfo("explorer.exe", server.Url) { UseShellExecute = false }).Dispose();

            return null;
        }

        // Tanpa msImplicitSignin dan --disable-sync, Edge masuk sendiri dengan akun Microsoft di Windows,
        // lalu menyalin data penjelajahan pengguna ke profil ini.
        return Process.Start(new ProcessStartInfo(edge,
            "--app=" + server.Url + " --user-data-dir=\"" + server.WindowProfile + "\" --no-first-run --no-default-browser-check"
            + " --disable-background-mode --disable-sync --disable-features=msImplicitSignin,Translate")
        {
            UseShellExecute = false,
        });
    }

    static bool BringToFront(Process window)
    {
        if (window == null || window.HasExited)
        {
            return false;
        }

        window.Refresh();
        var handle = window.MainWindowHandle;

        if (handle == IntPtr.Zero)
        {
            return false;
        }

        if (Native.IsIconic(handle))
        {
            Native.ShowWindow(handle, 9);
        }

        return Native.SetForegroundWindow(handle);
    }

    static string EdgePath()
    {
        foreach (var root in new[] { Registry.CurrentUser, Registry.LocalMachine })
        {
            using (var key = root.OpenSubKey(@"SOFTWARE\Microsoft\Windows\CurrentVersion\App Paths\msedge.exe"))
            {
                var path = key == null ? null : key.GetValue(null) as string;

                if (path != null && File.Exists(path.Trim('"')))
                {
                    return path.Trim('"');
                }
            }
        }

        return null;
    }

    void ShowStatus(string message, bool canStop, bool isWorking)
    {
        OnWindow(() =>
        {
            text.Text = message;
            stop.Visible = canStop;
            progress.Visible = isWorking;
            Show();
        });
    }

    void HideStatus()
    {
        OnWindow(Hide);
    }

    void OnWindow(Action action)
    {
        if (InvokeRequired)
        {
            Invoke(action);
        }
        else
        {
            action();
        }
    }
}

static class Native
{
    [DllImport("user32.dll")] public static extern bool SetProcessDPIAware();
    [DllImport("user32.dll")] public static extern bool AllowSetForegroundWindow(int process);
    [DllImport("user32.dll")] public static extern bool SetForegroundWindow(IntPtr window);
    [DllImport("user32.dll")] public static extern bool ShowWindow(IntPtr window, int command);
    [DllImport("user32.dll")] public static extern bool IsIconic(IntPtr window);
    [DllImport("kernel32.dll")] public static extern bool AllocConsole();
    [DllImport("kernel32.dll")] public static extern bool SetConsoleOutputCP(uint codePage);
    [DllImport("kernel32.dll", CharSet = CharSet.Unicode)] public static extern int GetShortPathName(string path, StringBuilder result, int size);

    [DllImport("kernel32.dll", CharSet = CharSet.Unicode)] static extern IntPtr CreateJobObject(IntPtr security, string name);
    [DllImport("kernel32.dll")] static extern bool SetInformationJobObject(IntPtr job, int kind, ref JobLimits limits, int size);
    [DllImport("kernel32.dll")] static extern bool AssignProcessToJobObject(IntPtr job, IntPtr process);
    [DllImport("icu.dll", CharSet = CharSet.Unicode, CallingConvention = CallingConvention.Cdecl)] static extern int ucal_getDefaultTimeZone(StringBuilder result, int size, out int error);

    [StructLayout(LayoutKind.Sequential)]
    struct JobLimits
    {
        public long ProcessTime, JobTime;
        public uint Flags;
        public UIntPtr MinimumMemory, MaximumMemory;
        public uint ProcessCount;
        public UIntPtr Affinity;
        public uint Priority, Scheduling;
        public ulong ReadCount, WriteCount, OtherCount, ReadBytes, WriteBytes, OtherBytes;
        public UIntPtr ProcessMemory, JobMemory, PeakProcessMemory, PeakJobMemory;
    }

    /// <summary>Semua proses yang dinyalakan program ini ikut berakhir bersamanya, termasuk kalau program ini dimatikan paksa.</summary>
    public static void StopChildrenWithThisProcess()
    {
        const uint killOnClose = 0x2000;
        const int extendedLimits = 9;

        // Sengaja tidak ditutup. Windows menutupnya saat program ini berakhir, dan itulah yang menghentikan proses lainnya.
        var job = CreateJobObject(IntPtr.Zero, null);
        var limits = new JobLimits { Flags = killOnClose };

        if (SetInformationJobObject(job, extendedLimits, ref limits, Marshal.SizeOf(limits)))
        {
            AssignProcessToJobObject(job, Process.GetCurrentProcess().Handle);
        }
    }

    /// <summary>Zona waktu Windows dengan nama yang dikenal PHP, misalnya Asia/Makassar.</summary>
    public static string TimeZone()
    {
        try
        {
            var name = new StringBuilder(128);
            int error;
            ucal_getDefaultTimeZone(name, name.Capacity, out error);

            return error <= 0 && Regex.IsMatch(name.ToString(), @"^[A-Za-z0-9_+\-/]+$") ? name.ToString() : "UTC";
        }
        catch (DllNotFoundException)
        {
            return "UTC";
        }
        catch (EntryPointNotFoundException)
        {
            return "UTC";
        }
    }
}
````

**(baru)** `installer/nginx.conf`

````nginx
# Templat untuk Chatbot.exe. Hanya 127.0.0.1 yang didengarkan, jadi perangkat lain di jaringan tidak bisa membuka aplikasi ini.
worker_processes 1;
master_process off;
daemon off;
# Alamat berikut dihitung dari folder server di folder data.
pid nginx.pid;
error_log logs/error.log;
events { worker_connections 1024; }

http {
    default_type application/octet-stream;
    types {
        text/html html; text/css css; application/javascript js; application/json json; font/woff2 woff2;
        image/png png; image/jpeg jpg jpeg; image/svg+xml svg; image/x-icon ico; text/plain txt;
    }
    access_log off;
    sendfile on;
    client_max_body_size 512m;
    fastcgi_buffer_size 512k;
    fastcgi_buffers 16 512k;

    server {
        listen 127.0.0.1:{WEB_PORT};
        server_name localhost 127.0.0.1;
        # nginx menolak nama pendek 8.3, sedangkan PHP membutuhkannya kalau nama foldernya memuat huruf di luar ASCII.
        root '{LONG_PROGRAM}/app/public';

        location / { try_files $uri /index.php?$query_string; }

        location = /index.php {
            fastcgi_pass 127.0.0.1:{PHP_PORT};
            fastcgi_read_timeout 660s; # Sedikit di atas batas menunggu model di config/chat.php.
            fastcgi_param QUERY_STRING $query_string;
            fastcgi_param REQUEST_METHOD $request_method;
            fastcgi_param CONTENT_TYPE $content_type;
            fastcgi_param CONTENT_LENGTH $content_length;
            fastcgi_param SCRIPT_FILENAME '{PROGRAM}/app/public/index.php';
            fastcgi_param SCRIPT_NAME /index.php;
            fastcgi_param REQUEST_URI $request_uri;
            fastcgi_param DOCUMENT_ROOT '{PROGRAM}/app/public';
            fastcgi_param SERVER_PROTOCOL $server_protocol;
            fastcgi_param REMOTE_ADDR $remote_addr;
            fastcgi_param REMOTE_PORT $remote_port;
            fastcgi_param SERVER_ADDR $server_addr;
            fastcgi_param SERVER_PORT $server_port;
            fastcgi_param SERVER_NAME $server_name;
            fastcgi_param REDIRECT_STATUS 200;
            fastcgi_param HTTP_PROXY "";
        }

        location ~ \.php$ { return 404; }
    }
}
````

**(baru)** `installer/php.ini`

````ini
; Templat untuk Chatbot.exe.
extension_dir = "{PROGRAM}/php/ext"
extension = curl
extension = fileinfo
extension = intl
extension = mbstring
extension = openssl
extension = pdo_sqlite
extension = sqlite3
extension = zip
zend_extension = opcache

curl.cainfo = "{PROGRAM}/cacert.pem"
openssl.cafile = "{PROGRAM}/cacert.pem"

memory_limit = 1024M
max_execution_time = 0
max_input_time = -1
upload_max_filesize = 512M
post_max_size = 512M

expose_php = Off
display_errors = Off
display_startup_errors = Off
log_errors = On
error_log = "{DATA}/server/logs/php.log"
sys_temp_dir = "{DATA}/server/temp"
upload_tmp_dir = "{DATA}/server/temp"
````

**(baru)** `installer/chatbot.iss`

````ini
; Pemasang Chatbot untuk Inno Setup 7. Dijalankan oleh buat-pemasang.ps1, yang mengisi Version, Content, dan Output.

#define DataFolder "{localappdata}\Chatbot\data"

[Setup]
; Jangan diganti. Nomor ini yang membuat versi baru dikenali sebagai pembaruan.
AppId={{6E0B6F0C-3E0B-4E0E-9C57-9A1B7F3D2C14}
AppName=Chatbot
AppVersion={#Version}
AppVerName=Chatbot {#Version}
VersionInfoVersion={#Version}
SetupArchitecture=x64
MinVersion=10.0.18362
PrivilegesRequired=lowest
DefaultDirName={autopf}\Chatbot
DisableProgramGroupPage=yes
; Nama ini dibuat Chatbot.exe selama berjalan.
AppMutex=ChatbotTerpasang
SetupIconFile={#Content}\app\public\favicon.ico
UninstallDisplayIcon={app}\Chatbot.exe
WizardStyle=modern
Compression=lzma2/max
SolidCompression=yes
OutputDir={#Output}
OutputBaseFilename=Chatbot-Setup-{#Version}

[Languages]
Name: "id"; MessagesFile: "Indonesian.isl"

[Messages]
SetupAppRunningError=Chatbot sedang berjalan.%n%nTutup dulu jendela Chatbot, tunggu sebentar, lalu klik OK. Klik Batal untuk keluar.
UninstallAppRunningError=Chatbot sedang berjalan.%n%nTutup dulu jendela Chatbot, tunggu sebentar, lalu klik OK. Klik Batal untuk keluar.

[Tasks]
Name: "desktopicon"; Description: "Buat pintasan di Desktop"

[InstallDelete]
; Sisa versi lama tidak boleh tercampur dengan versi baru. Hanya kalau foldernya memang berisi Chatbot.
Type: filesandordirs; Name: "{app}\app"; Check: IsUpdate
Type: filesandordirs; Name: "{app}\php"; Check: IsUpdate
Type: filesandordirs; Name: "{app}\nginx"; Check: IsUpdate
Type: filesandordirs; Name: "{app}\server"; Check: IsUpdate

[Files]
Source: "{#Content}\*"; DestDir: "{app}"; Flags: ignoreversion recursesubdirs createallsubdirs
Source: "{#Runtime}"; DestName: "vc_redist.x64.exe"; Flags: dontcopy

[Icons]
Name: "{autoprograms}\Chatbot"; Filename: "{app}\Chatbot.exe"
Name: "{autoprograms}\Atur ulang sandi Chatbot"; Filename: "{app}\Chatbot.exe"; Parameters: "--reset-password"
Name: "{autodesktop}\Chatbot"; Filename: "{app}\Chatbot.exe"; Tasks: desktopicon

[Run]
Filename: "{app}\Chatbot.exe"; Description: "Buka Chatbot"; Flags: nowait postinstall skipifsilent

[UninstallDelete]
Type: files; Name: "{app}\app\bootstrap\cache\*.php"

[Code]
const
  RuntimeKey = 'SOFTWARE\Microsoft\VisualStudio\14.0\VC\Runtimes\x64';
  { PHP yang dibawa dibuat dengan versi 14.44, dan tidak bisa berjalan dengan yang lebih lama. }
  RuntimeMinor = 44;
  SuccessNeedsRestart = 3010;
  NewerAlreadyInstalled = 1638;

var
  DeleteData: Boolean;

function IsUpdate: Boolean;
begin
  Result := FileExists(ExpandConstant('{app}\Chatbot.exe'));
end;

function HasRuntime: Boolean;
var
  Installed, Minor: Cardinal;
begin
  Result := RegQueryDWordValue(HKLM32, RuntimeKey, 'Installed', Installed) and (Installed = 1)
    and RegQueryDWordValue(HKLM32, RuntimeKey, 'Minor', Minor) and (Minor >= RuntimeMinor);

  if not Result then
    Result := RegQueryDWordValue(HKLM64, RuntimeKey, 'Installed', Installed) and (Installed = 1)
      and RegQueryDWordValue(HKLM64, RuntimeKey, 'Minor', Minor) and (Minor >= RuntimeMinor);
end;

{ Isi yang dikembalikan menghentikan pemasangan dan ditampilkan kepada pengguna. }
function PrepareToInstall(var NeedsRestart: Boolean): String;
var
  Code: Integer;
begin
  Result := '';

  if HasRuntime then
    exit;

  ExtractTemporaryFile('vc_redist.x64.exe');

  if not ShellExec('runas', ExpandConstant('{tmp}\vc_redist.x64.exe'), '/install /quiet /norestart', '', SW_SHOW, ewWaitUntilTerminated, Code) then
    Result := 'Microsoft Visual C++ Redistributable belum terpasang, dan izinnya tidak diberikan. Jalankan lagi pemasang ini, lalu pilih Ya saat Windows meminta izin.'
  else if (Code <> 0) and (Code <> SuccessNeedsRestart) and (Code <> NewerAlreadyInstalled) then
    Result := 'Microsoft Visual C++ Redistributable gagal dipasang (kode ' + IntToStr(Code) + ').';
end;

procedure CurUninstallStepChanged(CurUninstallStep: TUninstallStep);
var
  Data: String;
begin
  Data := ExpandConstant('{#DataFolder}');

  if (CurUninstallStep = usUninstall) and DirExists(Data) then
    DeleteData := SuppressibleMsgBox('Hapus juga semua data Chatbot di PC ini?' + #13#10#13#10
      + 'Percakapan, ingatan, lampiran, skill, dan API key akan hilang selamanya. Pilih Tidak kalau Anda mungkin memasang Chatbot lagi.' + #13#10#13#10 + Data,
      mbConfirmation, MB_YESNO or MB_DEFBUTTON2, IDNO) = IDYES;

  if (CurUninstallStep = usPostUninstall) and DeleteData then
  begin
    if not DelTree(Data, True, True, True) then
      SuppressibleMsgBox('Sebagian data tidak bisa dihapus. Hapus sendiri folder ini: ' + Data, mbError, MB_OK, IDOK);

    { Hanya berhasil kalau foldernya kosong. }
    RemoveDir(ExtractFileDir(Data));
  end;
end;
````

**(baru)** `installer/buat-pemasang.ps1`

````powershell
# Membuat Chatbot-Setup-<versi>.exe dari commit yang sedang dipakai. Perubahan yang belum di-commit tidak ikut.
# Membutuhkan Git, Node.js, Composer, dan Inno Setup 7 (winget install JRSoftware.InnoSetup.7 --scope user).

$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'

$root = Split-Path $PSScriptRoot
$output = Join-Path $PSScriptRoot 'hasil'
$downloads = Join-Path $output 'unduhan'
$work = Join-Path $output 'kerja'
$source = Join-Path $work 'sumber'
$content = Join-Path $work 'isi'
$testData = Join-Path $work 'data'

# Kalau salah satunya diperbarui, ganti alamat dan SHA-256-nya, lalu jalankan semua tes dengan PHP yang baru.
$components = @{
    php = @{
        Url = 'https://downloads.php.net/~windows/releases/php-8.4.29-nts-Win32-vs17-x64.zip'
        # PHP memindahkan versi lama ke sini.
        Archive = 'https://downloads.php.net/~windows/releases/archives/php-8.4.29-nts-Win32-vs17-x64.zip'
        Hash = 'ed349675f2a8d34dd19867285465ee594e24157c4969c1fe7538366892f0eaa6'
    }
    nginx = @{
        Url = 'https://nginx.org/download/nginx-1.30.9.zip'
        Hash = 'db2abd0f1a9fcee92a07ecaeb929a721fe40efe1171ea8cecb3317297791559a'
    }
    certificates = @{
        Url = 'https://curl.se/ca/cacert-2026-12-03.pem'
        Hash = 'e356a5219f234da64b8589947e3a6f1ed9fc0906358c8d354d804bf3c0ff2f12'
    }
    runtime = @{
        Url = 'https://download.visualstudio.microsoft.com/download/pr/c5d455ba-0384-409f-a5c4-c8faba4b0205/7ACA0477C32519E54D888102ECF02495C8C05F83D61858A73BF75958DDC29835/VC_redist.x64.exe'
        Hash = '7aca0477c32519e54d888102ecf02495c8c05f83d61858a73bf75958ddc29835'
    }
}

$phpFiles = 'php.exe', 'php-cgi.exe', 'php8.dll', 'license.txt', 'icu*.dll', 'libcrypto-3-x64.dll', 'libssl-3-x64.dll', 'libsqlite3.dll', 'libssh2.dll', 'nghttp2.dll', 'brotli*.dll'
$phpExtensions = 'curl', 'fileinfo', 'intl', 'mbstring', 'openssl', 'pdo_sqlite', 'sqlite3', 'zip', 'opcache'
$appFiles = 'app', 'bootstrap', 'config', 'database', 'public', 'resources', 'routes', 'vendor', 'artisan', 'composer.json', 'composer.lock'

function Invoke-Program([string] $name, [scriptblock] $command) {
    Write-Host "== $name"
    # Program seperti Composer menulis keterangan biasa ke stderr, dan itu bukan kegagalan.
    $ErrorActionPreference = 'Continue'
    & $command

    if ($LASTEXITCODE -ne 0) {
        throw "$name gagal (kode $LASTEXITCODE)."
    }
}

function Get-Component([string] $name) {
    $component = $components[$name]
    $file = Join-Path $downloads (Split-Path $component.Url -Leaf)

    if (-not (Test-Path $file)) {
        Write-Host "== Mengunduh $name"

        try {
            Invoke-WebRequest $component.Url -OutFile $file -UseBasicParsing
        } catch {
            if (-not $component.Archive) {
                throw
            }

            Invoke-WebRequest $component.Archive -OutFile $file -UseBasicParsing
        }
    }

    if ((Get-FileHash $file -Algorithm SHA256).Hash -ne $component.Hash) {
        throw "SHA-256 $file tidak cocok. Jangan dipakai. Hapus file itu, lalu coba lagi."
    }

    $file
}

# Nilai rahasia dari .env proyek ini, dan nama folder pengguna, tidak boleh ada di dalam pemasang.
function Assert-NoSecrets([string] $folder) {
    Write-Host '== Memeriksa rahasia'
    $forbidden = @($env:USERPROFILE, $env:USERPROFILE.Replace('\', '/'), $env:USERPROFILE.Replace('\', '\\'))

    if (Test-Path "$root\.env") {
        $forbidden += Get-Content "$root\.env" | Where-Object { $_ -match '^\w*(KEY|SECRET|PASSWORD|TOKEN)\w*=(.+)$' } |
            ForEach-Object { ($_ -split '=', 2)[1].Trim('"', "'", ' ') } | Where-Object { $_.Length -ge 12 -and $_ -ne 'null' }
    }

    $latin = [Text.Encoding]::GetEncoding(28591)

    foreach ($file in Get-ChildItem $folder -Recurse -File -Force) {
        if ($file.Name -like '.env*' -or $file.Name -like '*.sqlite*' -or $file.Name -eq 'auth.json') {
            throw "File ini tidak boleh ikut: $($file.FullName)"
        }

        $text = $latin.GetString([IO.File]::ReadAllBytes($file.FullName))

        foreach ($value in $forbidden) {
            if ($text.IndexOf($value, [StringComparison]::OrdinalIgnoreCase) -ge 0) {
                # Nilainya sengaja tidak ditampilkan.
                throw "File ini memuat rahasia atau folder pengguna dari PC ini: $($file.FullName)"
            }
        }
    }
}

$compiler = Get-ItemProperty 'HKCU:\Software\Microsoft\Windows\CurrentVersion\Uninstall\*', 'HKLM:\Software\Microsoft\Windows\CurrentVersion\Uninstall\*' -ErrorAction Ignore |
    Where-Object { $_.DisplayName -like 'Inno Setup*' -and $_.DisplayVersion -like '7.*' } | Sort-Object { [version] $_.DisplayVersion } -Descending |
    ForEach-Object { Join-Path $_.InstallLocation 'ISCC.exe' } | Where-Object { Test-Path $_ } | Select-Object -First 1

if (-not $compiler) {
    throw 'Inno Setup 7 belum terpasang. Jalankan: winget install JRSoftware.InnoSetup.7 --scope user'
}

if ((Get-Content "$root\config\app.php" -Raw) -notmatch "'version' => '(\d+\.\d+\.\d+)'") {
    throw 'Nomor versi di config\app.php tidak ditemukan.'
}

$version = $Matches[1]

if (Test-Path $work) {
    Remove-Item $work -Recurse -Force
}

New-Item -ItemType Directory -Force $downloads, $source, "$content\app", "$content\php\ext", "$content\server", $testData | Out-Null

# 1. Komponen resmi
$php = Get-Component php
$nginx = Get-Component nginx
$certificates = Get-Component certificates
$runtime = Get-Component runtime

$signature = Get-AuthenticodeSignature $runtime

if ($signature.Status -ne 'Valid' -or $signature.SignerCertificate.Subject -notlike '*O=Microsoft Corporation,*') {
    throw "Tanda tangan $runtime bukan dari Microsoft."
}

Expand-Archive $php "$work\php"
Expand-Archive $nginx "$work\nginx"
$phpFiles | ForEach-Object { Copy-Item "$work\php\$_" "$content\php" }
$phpExtensions | ForEach-Object { Copy-Item "$work\php\ext\php_$_.dll" "$content\php\ext" }
New-Item -ItemType Directory "$content\nginx" | Out-Null
$nginxFolder = (Get-ChildItem "$work\nginx" -Directory).FullName
Copy-Item "$nginxFolder\nginx.exe" "$content\nginx"
Copy-Item "$nginxFolder\docs" "$content\nginx" -Recurse
Copy-Item $certificates "$content\cacert.pem"

# 2. Aplikasinya, langsung dari commit
Push-Location $root

try {
    if (git status --porcelain --untracked-files=no) {
        Write-Warning 'Ada perubahan yang belum di-commit. Perubahan itu tidak ikut.'
    }

    Invoke-Program 'Mengambil isi commit' { git archive HEAD --output "$work\sumber.tar" }
} finally {
    Pop-Location
}

Invoke-Program 'Membuka isi commit' { & "$env:SystemRoot\System32\tar.exe" -xf "$work\sumber.tar" -C $source }
Push-Location $source

try {
    Invoke-Program 'Composer' { composer install --no-dev --optimize-autoloader --no-scripts --no-interaction --no-progress --quiet }
    Invoke-Program 'Paket JavaScript' { npm ci --no-audit --no-fund --loglevel=error }
    Invoke-Program 'Tampilan' { npm run build --silent }
} finally {
    Pop-Location
}

$appFiles | ForEach-Object { Copy-Item "$source\$_" "$content\app" -Recurse }
# Sudah menjadi public\build.
Remove-Item "$content\app\resources\js", "$content\app\resources\css" -Recurse
Copy-Item "$PSScriptRoot\nginx.conf", "$PSScriptRoot\php.ini" "$content\server"

# 3. Daftar paket dibuat dengan PHP yang dibawa. Ini sekaligus membuktikan PHP itu bisa menjalankan aplikasinya.
$ini = [IO.File]::ReadAllText("$content\server\php.ini").Replace('{PROGRAM}', $content.Replace('\', '/')).Replace('{DATA}', $testData.Replace('\', '/'))
[IO.File]::WriteAllText("$testData\php.ini", $ini)
$modules = & "$content\php\php.exe" -c "$testData\php.ini" -m
$missing = $phpExtensions | Where-Object { $_ -ne 'opcache' -and $modules -notcontains $_ }

if ($missing -or $modules -notcontains 'Zend OPcache') {
    throw "Ekstensi PHP tidak bisa dimuat: $missing"
}

$env:CHATBOT_DATA = $testData
Push-Location "$content\app"

try {
    Invoke-Program 'Daftar paket' { & "$content\php\php.exe" -c "$testData\php.ini" artisan package:discover --quiet }
    Invoke-Program 'Mencoba menyiapkan data' { & "$content\php\php.exe" -c "$testData\php.ini" artisan app:prepare --timezone=UTC }
} finally {
    Pop-Location
    Remove-Item Env:CHATBOT_DATA
}

# 4. Peluncur
$properties = "using System.Reflection;`n[assembly: AssemblyTitle(`"Chatbot`")]`n[assembly: AssemblyProduct(`"Chatbot`")]`n[assembly: AssemblyVersion(`"$version`")]"
[IO.File]::WriteAllText("$work\Versi.cs", $properties)
$csharp = "$env:SystemRoot\Microsoft.NET\Framework64\v4.0.30319\csc.exe"
Invoke-Program 'Chatbot.exe' {
    & $csharp /nologo /target:winexe /platform:x64 /optimize /codepage:65001 /warnaserror "/win32icon:$content\app\public\favicon.ico" /r:System.Windows.Forms.dll /r:System.Drawing.dll "/out:$content\Chatbot.exe" "$PSScriptRoot\Chatbot.cs" "$work\Versi.cs"
}

# 5. Pemasang
Assert-NoSecrets $content
Invoke-Program 'Pemasang' { & $compiler /Qp "/DVersion=$version" "/DContent=$content" "/DRuntime=$runtime" "/DOutput=$output" "$PSScriptRoot\chatbot.iss" }

$setup = Get-Item "$output\Chatbot-Setup-$version.exe"
Remove-Item $work -Recurse -Force
Write-Host ''
Write-Host "Selesai: $($setup.FullName) ($([Math]::Round($setup.Length / 1MB)) MB)"
Write-Host "SHA-256: $((Get-FileHash $setup -Algorithm SHA256).Hash)"
````

- [x] **Step 4: Commit**

Pemasang dibuat dari commit, jadi commit dulu.

```bash
git add -A -- . ':!tmp'
git commit -m "feat: pemasang Windows" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```

- [x] **Step 5: Buat pemasangnya**

Run: `powershell -NoProfile -ExecutionPolicy Bypass -File installer\buat-pemasang.ps1`
Expected: baris terakhir memuat `Selesai: …\Chatbot-Setup-1.0.0.exe` dan SHA-256-nya

### Task 4: Pemeriksaan akhir

- [x] **Step 1: Jalankan semua tes**

Run: `php artisan test --compact`, `npm test`, dan `vendor\bin\pint --test --format agent`
Expected: semuanya lolos

- [x] **Step 2: Pastikan aplikasi pengguna tidak berubah**

Buka `http://localhost:8000`. Expected: kode 200, tidak ada galat baru di `storage/logs`, dan jumlah baris database sama seperti sebelumnya.

- [x] **Step 3: Pasang sungguhan**

Pasang ke folder uji berhuruf aksen, buka, pastikan CSS dan JavaScript-nya termuat, tutup jendelanya, lalu hapus beserta datanya. `%LOCALAPPDATA%\Chatbot\claude` dan `antigravity` milik aplikasi pengguna tidak boleh ikut terhapus.

- [x] **Step 4: Perbarui status spesifikasi dan commit**

```bash
git add -A -- . ':!tmp'
git commit -m "docs: catat hasil tahap 14" -m "Co-Authored-By: Claude Code <noreply@anthropic.com>"
```
