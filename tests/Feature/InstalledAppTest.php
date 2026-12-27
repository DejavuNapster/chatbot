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

    public function test_sisa_pembaruan_dibersihkan_saat_aplikasi_dibuka(): void
    {
        $names = ['Chatbot-Setup-0.9.0.exe', 'Chatbot-Setup-'.config('app.version').'.exe', 'Chatbot-Setup-99.0.0.exe', 'pasang.txt', 'unduhan.part'];
        File::ensureDirectoryExists($this->folder.'\\pembaruan');
        array_map(fn (string $name) => File::put($this->folder.'\\pembaruan\\'.$name, 'x'), $names);

        $result = $this->artisanInFolder('app:prepare');

        $this->assertTrue($result->successful(), $result->output().$result->errorOutput());
        // Yang lebih baru belum terpasang, jadi tidak perlu diunduh lagi.
        $this->assertSame(['Chatbot-Setup-99.0.0.exe'], array_map(basename(...), File::glob($this->folder.'\\pembaruan\\*')));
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
