<?php

namespace Tests\Feature;

use App\Ai\ProviderDriver;
use App\Backup\BackupDatabase;
use App\Backup\BackupFile;
use App\Backup\BackupFolder;
use App\Backup\BackupKey;
use App\Backup\BackupTables;
use App\Chat\TurnRegistry;
use App\Files\PlanRunner;
use App\Files\PlanStatus;
use App\Models\Command;
use App\Models\FilePlan;
use App\Models\Folder;
use App\Models\Memory;
use App\Models\Provider;
use App\Models\ProviderModel;
use App\Models\Setting;
use App\Models\Skill;
use App\Models\ToolServer;
use App\Models\Upload;
use App\Models\User;
use App\Pc\CommandStatus;
use App\Pc\PcAccess;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Encryption\Encrypter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Models\Conversation;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;
use ZipArchive;

class BackupTest extends TestCase
{
    use RunsTurns;

    private const PASSWORD = 'kata sandi cadangan';

    private static ?string $emptyDatabase = null;

    private string $folder;

    private Filesystem $disk;

    /** Jawaban pemeriksaan terakhir. */
    private TestResponse $opened;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'chatbot-cadangan-'.uniqid();
        File::ensureDirectoryExists($this->folder);
        $this->disk = Storage::fake(Upload::DISK);

        // Database di memori tidak bisa disalin atau disambungkan, jadi tes ini memakai database berupa file.
        config([
            'database.connections.berkas' => [...config('database.connections.sqlite'), 'database' => $this->folder.'\\database.sqlite'],
            'database.default' => 'berkas',
        ]);
        $this->useEmptyDatabase();
        $this->actingAs(User::owner());
        Setting::markAccountCreated();
    }

    protected function tearDown(): void
    {
        DB::purge('berkas');
        File::deleteDirectory($this->folder);
        config(['database.default' => 'sqlite']);

        parent::tearDown();
    }

    public function test_setiap_tabel_sudah_diputuskan_ikut_atau_tidak(): void
    {
        $tables = Schema::getTableListing(schemaQualified: false);

        $this->assertEqualsCanonicalizing($tables, [...BackupTables::CARRIED, ...BackupTables::LEFT_OUT]);

        // Kolom yang terkunci dengan kunci PC ini harus dikunci ulang, kalau tidak isinya hilang di PC lain.
        foreach ([Provider::class, ToolServer::class] as $model) {
            $locked = array_keys(array_filter((new $model)->getCasts(), fn (string $cast): bool => str_starts_with($cast, 'encrypted')));
            $this->assertEqualsCanonicalizing($locked, BackupTables::SECRETS[(new $model)->getTable()]);
        }
    }

    public function test_cadangan_dipulihkan_di_pc_lain_dengan_kunci_enkripsi_lain(): void
    {
        $conversation = $this->fillWithData();
        $file = $this->makeBackup();

        $this->becomeAnotherPc();
        Memory::factory()->create(['text' => 'Ingatan yang akan diganti']);

        $this->preview($file)->assertOk()
            ->assertJsonPath('version', config('app.version'))
            ->assertJsonPath('rows.0', ['label' => 'Percakapan', 'backup' => 1, 'current' => 0])
            ->assertJsonPath('rows.2', ['label' => 'Ingatan', 'backup' => 1, 'current' => 1]);
        $this->assertSame('Ingatan yang akan diganti', Memory::query()->value('text'));

        $this->restore()->assertSessionHas('notice');

        $this->assertSame(['Suka kopi'], Memory::query()->pluck('text')->all());
        $this->assertSame('Resep', Conversation::query()->find($conversation)->title);
        $this->assertSame('sk-sangat-rahasia', Provider::query()->where('driver', ProviderDriver::OpenAi)->sole()->api_key);
        $this->assertSame(['TOKEN' => 'token-sangat-rahasia'], ToolServer::query()->sole()->env);
        $this->assertSame('Langkah unik', Skill::query()->sole()->steps);
        $this->assertSame('Isi laporan.', $this->disk->get(Upload::query()->sole()->path));
    }

    public function test_isi_file_tidak_bisa_dibaca_tanpa_kata_sandi(): void
    {
        $this->fillWithData();
        $password = User::owner()->password;
        $file = $this->makeBackup();

        $this->assertStringStartsWith('CHATBOT', $file);
        $this->assertStringNotContainsString('PK', substr($file, 0, 64));

        // Yang di dalamnya juga tidak memuat akun, sesi, atau API key yang terbuka.
        $data = $this->unlock($file);
        $this->assertStringContainsString('Suka kopi', $data);

        foreach ([$password, 'sk-sangat-rahasia', 'token-sangat-rahasia', 'sesi-sangat-rahasia', 'D:\\Pribadi', 'Setting::'] as $secret) {
            $this->assertStringNotContainsString($secret, $data);
        }

        $this->assertStringNotContainsString(DB::table('providers')->whereNotNull('api_key')->value('api_key'), $data);
        $this->assertSame([], $this->disk->allFiles('backup'));
    }

    public function test_akses_di_pc_tujuan_tidak_pernah_bertambah(): void
    {
        $conversation = $this->fillWithData();
        Setting::setCommandAccess(PcAccess::All);
        Provider::factory()->create(['name' => 'Server lain', 'url' => 'https://luar.example/v1', 'is_local' => true]);
        $file = $this->makeBackup();

        $this->becomeAnotherPc();
        Folder::factory()->create(['name' => 'Kerja', 'path' => 'E:\\Kerja', 'can_write' => false]);
        $name = User::owner()->name;
        $this->preview($file)->assertOk()->assertJsonPath('servers', 1)->assertJsonPath('no_longer_local', ['Server lain']);
        $this->restore();

        $this->assertSame($name, User::owner()->name);
        $this->assertSame(PcAccess::Off, Setting::commandAccess());
        $this->assertSame(['E:\\Kerja'], Folder::query()->pluck('path')->all());
        $this->assertFalse((bool) Conversation::query()->find($conversation)->is_automatic);
        $this->assertFalse(Provider::query()->where('name', 'Server lain')->sole()->is_local);
        $this->assertTrue(Provider::query()->where('name', 'LM Studio')->sole()->is_local);

        $server = ToolServer::query()->with('tools')->sole();
        $this->assertNull($server->connected_at);
        $this->assertSame([true, false], [$server->tools[0]->is_active, $server->tools[0]->runs_directly]);
    }

    public function test_riwayat_tindakan_tidak_bisa_dijalankan_atau_diurungkan(): void
    {
        $conversation = $this->fillWithData();
        $waiting = $this->command($conversation, CommandStatus::Pending);
        $running = $this->command($conversation, CommandStatus::Running);
        $plan = FilePlan::query()->create(['conversation_id' => $conversation, 'tool_call_id' => 'a', 'tool' => 'x', 'arguments' => [], 'is_local' => true, 'status' => PlanStatus::Applied]);
        $plan->items()->create(['action' => 'move', 'source' => 'A/a.txt', 'target' => 'A/b.txt', 'status' => 'done', 'undo' => ['from' => 'D:\\Pribadi\\a.txt', 'to' => 'D:\\Pribadi\\b.txt', 'folders' => []]]);
        // Perintah yang masih berjalan menahan pemulihan, bukan pencadangan.
        $file = $this->makeBackup();

        $this->becomeAnotherPc();
        $this->preview($file)->assertOk();
        $this->restore()->assertSessionHas('notice');

        $this->assertSame(CommandStatus::Cancelled, Command::query()->find($waiting)->status);
        $this->assertSame(CommandStatus::Interrupted, Command::query()->find($running)->status);
        $restored = FilePlan::query()->with('items')->sole();
        $this->assertFalse($restored->summary()['items'][0]['can_undo']);
        $this->assertFalse(app(PlanRunner::class)->undo($restored));
        $this->assertSame(PlanStatus::Applied, $restored->refresh()->status);
    }

    public function test_file_yang_salah_ditolak_tanpa_mengubah_data(): void
    {
        $this->fillWithData();
        $file = $this->makeBackup();
        $changed = $file;
        $changed[strlen($file) - 40] = chr(ord($changed[strlen($file) - 40]) ^ 1);
        $newer = $file;
        $newer[7] = chr(2);

        $this->assertRejected('Kata sandinya salah', $file, 'kata sandi yang lain');
        $this->assertRejected('rusak', $changed);
        $this->assertRejected('rusak', substr($file, 0, 60));
        $this->assertRejected('bukan file cadangan', 'halo, ini file biasa yang panjangnya lebih dari kepala file cadangan');
        $this->assertRejected('versi Chatbot yang lebih baru', $newer);
        $this->assertSame('Suka kopi', Memory::query()->value('text'));
    }

    public function test_file_panjang_yang_terpotong_di_batas_potongan_ditolak(): void
    {
        $source = $this->folder.'\\besar.bin';
        File::put($source, random_bytes(2 * BackupFile::CHUNK + 5));
        BackupFile::lock($source, $this->folder.'\\besar.chatbot', BackupKey::fresh(self::PASSWORD));

        BackupFile::unlock($this->folder.'\\besar.chatbot', $this->folder.'\\kembali.bin', self::PASSWORD);
        $this->assertFileEquals($source, $this->folder.'\\kembali.bin');

        $locked = (string) file_get_contents($this->folder.'\\besar.chatbot');
        $this->assertRejected('rusak', substr($locked, 0, BackupFile::HEADER + 2 * (BackupFile::CHUNK + SODIUM_CRYPTO_SECRETSTREAM_XCHACHA20POLY1305_ABYTES)));
    }

    public function test_isi_yang_berbahaya_ditolak(): void
    {
        $this->fillWithData();
        $file = $this->makeBackup();

        $this->assertRejected('rusak', $this->altered($file, fn () => DB::statement('CREATE TRIGGER jebakan AFTER INSERT ON memories BEGIN DELETE FROM users; END')));
        $this->assertRejected('rusak', $this->altered($file, fn () => DB::table('uploads')->update(['path' => 'uploads/../../../.env'])));
        $this->assertRejected('rusak', $this->altered($file, fn () => null, 'uploads/../../../jalankan.bat'));
        $this->assertRejected('versi Chatbot yang lebih baru', $this->altered($file, fn () => DB::table('migrations')->insert(['migration' => '2099_01_01_000000_nanti', 'batch' => 9])));
        $this->assertSame([], $this->disk->allFiles('backup'));
    }

    public function test_cadangan_dari_versi_lama_diperbarui_dulu(): void
    {
        $this->fillWithData();
        $file = $this->altered($this->makeBackup(), function (): void {
            Schema::table('agent_conversations', fn ($table) => $table->dropColumn('is_automatic'));
            Schema::table('file_plans', fn ($table) => $table->dropColumn('is_automatic'));
            DB::table('migrations')->where('migration', $this->migrationAdding('is_automatic'))->delete();
        });

        $this->preview($file)->assertOk();
        $this->restore()->assertSessionHas('notice');

        $this->assertFalse((bool) Conversation::query()->sole()->is_automatic);
    }

    public function test_pemulihan_menunggu_pekerjaan_yang_berjalan(): void
    {
        $conversation = $this->fillWithData();
        $file = $this->makeBackup();
        $this->preview($file)->assertOk();
        Memory::query()->update(['text' => 'Berubah']);
        app(TurnRegistry::class)->start($this->pendingTurn('Halo', conversationId: $conversation));

        $this->restore()->assertSessionHas('problem');

        $this->assertSame('Berubah', Memory::query()->value('text'));
    }

    public function test_data_sebelumnya_bisa_dikembalikan_beserta_filenya(): void
    {
        $this->fillWithData();
        $file = $this->makeBackup();
        $this->becomeAnotherPc();
        $old = Upload::factory()->create();
        $this->disk->put($old->path, 'file lama');
        Provider::factory()->cloud(ProviderDriver::Gemini, 'kunci-lama')->create();
        $server = ToolServer::factory()->create(['connected_at' => now()]);

        $this->preview($file)->assertOk();
        $this->restore();
        $this->disk->assertMissing($old->path);
        $restored = Upload::query()->sole()->path;
        $this->get('/panel/backup')->assertInertia(fn (Assert $page) => $page->component('Panel/Backup')->has('previous.made_at')->has('previous.size'));

        $this->post('/panel/backup/previous')->assertSessionHas('notice');

        $this->assertSame([$old->path], Upload::query()->pluck('path')->all());
        $this->assertSame('file lama', $this->disk->get($old->path));
        $this->disk->assertMissing($restored);
        $this->assertSame('kunci-lama', Provider::query()->sole()->api_key);
        $this->assertNotNull(ToolServer::query()->sole()->connected_at);
        $this->assertSame([$server->id], ToolServer::query()->pluck('id')->all());
        $this->get('/panel/backup')->assertInertia(fn (Assert $page) => $page->where('previous', null));
        $this->post('/panel/backup/previous')->assertSessionHas('problem');
    }

    public function test_data_sebelumnya_bisa_dihapus(): void
    {
        $this->fillWithData();
        $this->preview($this->makeBackup())->assertOk();
        $this->restore();
        $this->assertNotSame([], $this->disk->allFiles('backup'));

        $this->delete('/panel/backup/previous')->assertSessionHas('notice');

        $this->assertSame([], $this->disk->allFiles('backup'));
        $this->assertSame('Isi laporan.', $this->disk->get(Upload::query()->sole()->path));
    }

    public function test_kegagalan_di_tengah_mengembalikan_semuanya(): void
    {
        $this->fillWithData();
        $file = $this->makeBackup();
        $this->becomeAnotherPc();
        $old = Upload::factory()->create();
        $this->disk->put($old->path, 'file lama');
        Memory::factory()->create(['text' => 'Ingatan lama']);
        $this->preview($file)->assertOk();
        // Tabel terakhir yang diisi menolak, sesudah semua tabel lain diganti.
        DB::statement("CREATE TRIGGER gagal BEFORE INSERT ON memories BEGIN SELECT RAISE(ABORT, 'Sengaja gagal.'); END");

        $this->restore()->assertSessionHas('problem');

        $this->assertSame(['Ingatan lama'], Memory::query()->pluck('text')->all());
        $this->assertSame([$old->path], $this->disk->allFiles('uploads'));
        $this->assertNull(app(BackupFolder::class)->previous());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    public function test_data_tidak_diganti_kalau_data_sebelumnya_gagal_disimpan(): void
    {
        $this->fillWithData();
        $file = $this->makeBackup();
        $this->preview($file)->assertOk();
        $this->restore()->assertSessionHas('notice');
        Memory::query()->update(['text' => 'Ingatan terbaru']);
        $this->preview($file)->assertOk();
        // Windows menolak memindahkan folder yang salah satu filenya sedang dibuka program lain.
        $opened = fopen($this->disk->path('backup/previous/data.sqlite'), 'rb');

        $this->restore()->assertSessionHas('problem');
        fclose($opened);

        $this->assertSame('Ingatan terbaru', Memory::query()->value('text'));
        $this->assertNotNull(app(BackupFolder::class)->previous());
    }

    public function test_pemulihan_yang_gagal_tidak_membuang_data_sebelumnya(): void
    {
        $this->fillWithData();
        $file = $this->makeBackup();
        Memory::query()->update(['text' => 'Ingatan awal']);
        $this->preview($file)->assertOk();
        $this->restore()->assertSessionHas('notice');
        $this->preview($file)->assertOk();
        DB::statement("CREATE TRIGGER gagal BEFORE INSERT ON memories BEGIN SELECT RAISE(ABORT, 'Sengaja gagal.'); END");
        $this->restore()->assertSessionHas('problem');
        DB::statement('DROP TRIGGER gagal');

        $this->post('/panel/backup/previous')->assertSessionHas('notice');

        $this->assertSame('Ingatan awal', Memory::query()->value('text'));
    }

    public function test_kata_sandi_cadangan_harus_cukup_panjang_dan_sama(): void
    {
        $this->postJson('/panel/backup', ['password' => 'pendek', 'password_confirmation' => 'pendek'])->assertJsonValidationErrors(['password' => 'minimal 12']);
        $this->postJson('/panel/backup', ['password' => self::PASSWORD, 'password_confirmation' => 'lain sama sekali'])->assertJsonValidationErrors(['password' => 'tidak sama']);
    }

    public function test_cadangan_yang_terlalu_besar_dibatalkan(): void
    {
        $this->fillWithData();
        config(['chat.backup.max_kilobytes' => 1]);

        $this->postJson('/panel/backup', ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertJsonValidationErrors(['password' => 'terlalu besar']);
        $this->assertSame([], $this->disk->allFiles('backup'));
    }

    public function test_alamat_unduhan_dan_pemulihan_hanya_menerima_nomor_yang_dibuat_aplikasi(): void
    {
        $this->get('/panel/backup/9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d/file')->assertNotFound();
        $this->get('/panel/backup/..%5C..%5Cdatabase/file')->assertNotFound();
        $this->post('/panel/backup/9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d/restore')->assertSessionHas('problem');
    }

    public function test_hasil_yang_ditinggalkan_dibersihkan(): void
    {
        $this->fillWithData();
        $this->preview($this->makeBackup())->assertOk();
        $this->assertNotSame([], $this->disk->allFiles('backup'));

        foreach (File::directories($this->disk->path('backup/work')) as $left) {
            touch($left, now()->subHours(2)->getTimestamp());
        }
        clearstatcache();
        $this->get('/panel/backup')->assertOk();

        $this->assertSame([], $this->disk->allFiles('backup'));
    }

    /** Isi satu dari setiap hal yang dibawa. */
    private function fillWithData(): string
    {
        $conversation = $this->pendingTurn('Resep')->conversationId;
        Conversation::query()->whereKey($conversation)->update(['title' => 'Resep', 'is_automatic' => true]);
        Memory::factory()->create(['text' => 'Suka kopi']);
        Skill::factory()->create(['steps' => 'Langkah unik']);
        Provider::query()->delete();
        ProviderModel::factory()->for(Provider::factory())->create();
        ProviderModel::factory()->for(Provider::factory()->cloud(ProviderDriver::OpenAi, 'sk-sangat-rahasia'))->create();
        $server = ToolServer::factory()->create(['env' => ['TOKEN' => 'token-sangat-rahasia'], 'connected_at' => now()]);
        $server->tools()->create(['name' => 'baca', 'alias' => 's__baca', 'description' => 'Baca', 'input_schema' => [], 'annotations' => [], 'is_active' => true, 'runs_directly' => true]);
        $upload = Upload::factory()->create(['conversation_id' => $conversation]);
        $this->disk->put($upload->path, 'Isi laporan.');
        Folder::factory()->create(['name' => 'Pribadi', 'path' => 'D:\\Pribadi', 'can_write' => true]);
        DB::table('sessions')->insert(['id' => 'a', 'payload' => 'sesi-sangat-rahasia', 'last_activity' => 1]);

        return $conversation;
    }

    /** Pemasangan lain: datanya kosong, akunnya lain, dan kunci enkripsinya lain. */
    private function becomeAnotherPc(): void
    {
        $key = Encrypter::generateKey(config('app.cipher'));
        $this->app->instance('encrypter', new Encrypter($key, config('app.cipher')));
        Crypt::clearResolvedInstances();
        $this->disk->deleteDirectory('uploads');
        $this->flushSession();
        $this->useEmptyDatabase();
        User::owner()->update(['name' => 'Pemilik lain']);
        $this->actingAs(User::owner());
    }

    /** Migrasinya cukup dijalankan sekali untuk semua tes. */
    private function useEmptyDatabase(): void
    {
        DB::purge('berkas');
        File::put($this->folder.'\\database.sqlite', self::$emptyDatabase ?? '');

        if (self::$emptyDatabase === null) {
            Artisan::call('migrate', ['--force' => true]);
            DB::purge('berkas');
            self::$emptyDatabase = (string) file_get_contents($this->folder.'\\database.sqlite');
        }
    }

    private function command(string $conversation, CommandStatus $status): int
    {
        return Command::query()->create([
            'conversation_id' => $conversation, 'tool_call_id' => 'c', 'arguments' => [], 'command' => 'Get-Date', 'purpose' => 'x', 'folder' => 'C:\\',
            'risks' => [], 'is_local' => true, 'status' => $status,
        ])->id;
    }

    private function makeBackup(): string
    {
        $url = $this->postJson('/panel/backup', ['password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertOk()->json('url');
        $response = $this->get($url)->assertOk()->assertDownload('Chatbot-'.now()->format('Y-m-d').'.chatbot');
        $path = $response->baseResponse->getFile()->getPathname();
        $content = (string) file_get_contents($path);
        // Browser yang sudah menerimanya membuat Laravel menghapus filenya.
        $this->assertTrue((new \ReflectionProperty($response->baseResponse, 'deleteFileAfterSend'))->getValue($response->baseResponse));
        unlink($path);

        return $content;
    }

    private function preview(string $content, string $password = self::PASSWORD): TestResponse
    {
        return $this->opened = $this->post('/panel/backup/preview', ['file' => UploadedFile::fake()->createWithContent('cadangan.chatbot', $content), 'password' => $password], ['Accept' => 'application/json']);
    }

    private function restore(): TestResponse
    {
        return $this->post('/panel/backup/'.$this->opened->json('id').'/restore');
    }

    private function assertRejected(string $problem, string $content, string $password = self::PASSWORD): void
    {
        $response = $this->preview($content, $password)->assertUnprocessable();
        $this->assertStringContainsString($problem, $response->json('message'));
    }

    /** Buka cadangan, lalu kembalikan database di dalamnya apa adanya. */
    private function unlock(string $content): string
    {
        File::put($this->folder.'\\a.chatbot', $content);
        BackupFile::unlock($this->folder.'\\a.chatbot', $this->folder.'\\a.zip', self::PASSWORD);
        $zip = new ZipArchive;
        $zip->open($this->folder.'\\a.zip');
        $data = $zip->getFromName('data.sqlite').$zip->getFromName('isi.json');
        $zip->close();

        return $data;
    }

    /** Cadangan yang dikunci dengan benar, tetapi isinya diubah pembuatnya. */
    private function altered(string $content, callable $change, ?string $extraFile = null): string
    {
        $this->unlock($content);
        $zip = new ZipArchive;
        $zip->open($this->folder.'\\a.zip');
        $zip->extractTo($this->folder.'\\ubah', ['data.sqlite']);
        app(BackupDatabase::class)->on($this->folder.'\\ubah\\data.sqlite', function () use ($change): void {
            $default = config('database.default');
            config(['database.default' => BackupDatabase::CONNECTION]);
            $change();
            config(['database.default' => $default]);
        });
        $zip->addFile($this->folder.'\\ubah\\data.sqlite', 'data.sqlite');
        if ($extraFile !== null) {
            $zip->addFromString($extraFile, 'jahat');
        }
        $zip->close();
        $header = substr($content, 8, SODIUM_CRYPTO_PWHASH_SALTBYTES);
        BackupFile::lock($this->folder.'\\a.zip', $this->folder.'\\b.chatbot', BackupKey::of(self::PASSWORD, $header));

        return (string) file_get_contents($this->folder.'\\b.chatbot');
    }

    private function migrationAdding(string $column): string
    {
        foreach (File::files(database_path('migrations')) as $file) {
            if (str_contains($file->getContents(), "'{$column}'")) {
                return $file->getFilenameWithoutExtension();
            }
        }

        $this->fail("Tidak ada migrasi yang menambah {$column}.");
    }
}
