<?php

namespace Tests\Feature;

use App\Backup\BackupLock;
use App\Chat\TurnRegistry;
use App\Updates\UpdateLock;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class UpdateTest extends TestCase
{
    use RunsTurns;

    private const LATEST = 'https://api.github.com/repos/DejavuNapster/chatbot-rilis/releases/latest';

    private const DOWNLOADS = 'https://github.com/DejavuNapster/chatbot-rilis/releases/download/';

    private const SETUP = 'isi pemasang versi baru';

    private string $folder;

    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = sys_get_temp_dir().DIRECTORY_SEPARATOR.'chatbot-pembaruan-'.uniqid();
        File::ensureDirectoryExists($this->folder);
        config(['app.version' => '1.2.0', 'chat.data_folder' => $this->folder]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->folder);

        parent::tearDown();
    }

    public function test_versi_yang_lebih_baru_ditawarkan(): void
    {
        $this->travelTo('2026-12-27 10:00:00');
        $this->fakeGitHub();
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('update', ['is_due' => true, 'can_install' => true, 'release' => null]));

        $this->check()->assertNoContent();

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('update', [
            'is_due' => false,
            'can_install' => true,
            'release' => ['version' => '1.10.0', 'notes' => 'Perbaikan **penting**.', 'published_at' => '2026-12-28T01:00:00Z', 'size' => strlen(self::SETUP)],
        ]));
        $this->get('/panel/updates')->assertInertia(fn (Assert $page) => $page
            ->component('Panel/Updates')
            ->where('version', '1.2.0')
            ->where('checkedAt', now()->toIso8601String())
            ->where('update.release.version', '1.10.0'));
        Http::assertSent(fn (Request $request): bool => $request->url() === self::LATEST && $request->header('User-Agent') === ['Chatbot'] && ! $request->hasHeader('Authorization'));
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('unusableReleases')]
    public function test_rilis_yang_tidak_cocok_tidak_ditawarkan(array $changes): void
    {
        $this->fakeGitHub($changes);

        $this->check()->assertNoContent();

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('update.release', null)->where('update.is_due', false));
        $this->install()->assertUnprocessable();
        Http::assertSentCount(1);
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function unusableReleases(): array
    {
        return [
            'versi yang sama' => [['tag_name' => 'v1.2.0', 'assets.0.name' => 'Chatbot-Setup-1.2.0.exe', 'assets.0.browser_download_url' => self::DOWNLOADS.'v1.2.0/Chatbot-Setup-1.2.0.exe']],
            'versi lama' => [['tag_name' => 'v1.1.9', 'assets.0.name' => 'Chatbot-Setup-1.1.9.exe', 'assets.0.browser_download_url' => self::DOWNLOADS.'v1.1.9/Chatbot-Setup-1.1.9.exe']],
            'draf' => [['draft' => true]],
            'prarilis' => [['prerelease' => true]],
            'tag berisi folder' => [['tag_name' => 'v1.10.0/../../x']],
            'tag tanpa v' => [['tag_name' => '1.10.0']],
            'tanpa file' => [['assets' => []]],
            'nama file lain' => [['assets.0.name' => 'Lain.exe']],
            'tanpa SHA-256' => [['assets.0.digest' => null]],
            'terlalu besar' => [['assets.0.size' => 600 * 1024 * 1024]],
            'kosong' => [['assets.0.size' => 0]],
            'unduhan dari repo lain' => [['assets.0.browser_download_url' => 'https://github.com/orang-lain/repo/releases/download/v1.10.0/Chatbot-Setup-1.10.0.exe']],
        ];
    }

    public function test_pemeriksaan_berikutnya_menunggu_sehari(): void
    {
        $this->fakeGitHub();
        $this->check();

        $this->travel(23)->hours();
        $this->assertFalse($this->isDue());
        $this->travel(2)->hours();
        $this->assertTrue($this->isDue());
    }

    public function test_pemeriksaan_yang_gagal_dijelaskan_dan_dicoba_lagi_setelah_satu_jam(): void
    {
        $this->fakeGitHub();
        $this->check();
        $this->travel(25)->hours();
        Http::swap(new Factory);
        Http::preventStrayRequests();
        Http::fake([self::LATEST => Http::failedConnection()]);

        $this->check()->assertUnprocessable()->assertJsonPath('message', 'GitHub tidak bisa dihubungi. Periksa sambungan internetnya.');

        $this->assertFalse($this->isDue());
        // Yang gagal tidak dihitung sebagai pemeriksaan terakhir.
        $this->get('/panel/updates')->assertInertia(fn (Assert $page) => $page->where('update.release.version', '1.10.0')->where('checkedAt', now()->subHours(25)->toIso8601String()));
        $this->travel(61)->minutes();
        $this->assertTrue($this->isDue());
    }

    #[DataProvider('failures')]
    public function test_jawaban_galat_dari_github_dijelaskan(int $status, string $message): void
    {
        Http::fake([self::LATEST => Http::response(['message' => 'x'], $status)]);

        $this->check()->assertUnprocessable()->assertJsonPath('message', $message);
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function failures(): array
    {
        return [
            'dibatasi' => [403, 'GitHub sedang membatasi permintaan. Coba lagi satu jam lagi.'],
            'bermasalah' => [502, 'Versi terbaru gagal diperiksa (kode 502). Coba lagi nanti.'],
            'dialihkan' => [301, 'Versi terbaru gagal diperiksa (kode 301). Coba lagi nanti.'],
        ];
    }

    public function test_pemasang_diunduh_lalu_diserahkan_ke_peluncur(): void
    {
        $this->fakeGitHub();
        $this->check();

        $this->install()->assertNoContent();

        $this->assertSame(self::SETUP, file_get_contents($this->folder.'/pembaruan/Chatbot-Setup-1.10.0.exe'));
        $this->assertSame('Chatbot-Setup-1.10.0.exe', file_get_contents($this->folder.'/pembaruan/pasang.txt'));
        $this->assertSame(['Chatbot-Setup-1.10.0.exe', 'pasang.txt'], $this->files());
    }

    public function test_pemasang_yang_sudah_diunduh_dipakai_lagi_kalau_masih_utuh(): void
    {
        $this->fakeGitHub();
        $this->check();
        $this->install();

        $this->install()->assertNoContent();
        Http::assertSentCount(2);

        File::put($this->folder.'/pembaruan/Chatbot-Setup-1.10.0.exe', str_repeat('x', strlen(self::SETUP)));
        $this->install()->assertNoContent();
        Http::assertSentCount(3);
        $this->assertSame(self::SETUP, file_get_contents($this->folder.'/pembaruan/Chatbot-Setup-1.10.0.exe'));
    }

    #[DataProvider('badDownloads')]
    public function test_unduhan_yang_tidak_cocok_dibuang(string $body, int $status, string $message): void
    {
        $this->fakeGitHub(download: Http::response($body, $status));
        $this->check();

        $this->install()->assertUnprocessable()->assertJsonPath('message', $message);

        $this->assertSame([], $this->files());
    }

    /**
     * @return array<string, array{string, int, string}>
     */
    public static function badDownloads(): array
    {
        $damaged = 'File yang diunduh tidak cocok dengan catatan rilisnya, jadi dibuang. Coba lagi.';

        return [
            'isinya diganti' => [strrev(self::SETUP), 200, $damaged],
            'terpotong' => [substr(self::SETUP, 0, 5), 200, $damaged],
            'galat' => ['Not Found', 404, 'Unduhan gagal (kode 404). Coba lagi nanti.'],
        ];
    }

    public function test_unduhan_yang_terputus_tidak_menyisakan_file(): void
    {
        $this->fakeGitHub(download: Http::failedConnection());
        $this->check();

        $this->install()->assertUnprocessable()->assertJsonPath('message', 'Unduhan terputus. Periksa sambungan internetnya, lalu coba lagi.');

        $this->assertSame([], $this->files());
    }

    public function test_kemajuan_unduhan_bisa_dilihat(): void
    {
        $this->getJson('/panel/updates/progress')->assertExactJson(['received' => 0]);

        File::ensureDirectoryExists($this->folder.'/pembaruan');
        File::put($this->folder.'/pembaruan/unduhan.part', 'separuh');

        $this->getJson('/panel/updates/progress')->assertExactJson(['received' => 7]);
    }

    public function test_hanya_satu_unduhan_yang_berjalan(): void
    {
        $this->fakeGitHub();
        $this->check();

        $response = $this->app->make(UpdateLock::class)->during(fn (): TestResponse => $this->install());

        $response->assertUnprocessable()->assertJsonPath('message', 'Pembaruan ini sedang diunduh. Tunggu sampai selesai.');
        Http::assertSentCount(1);
    }

    public function test_tidak_dipasang_selama_data_dicadangkan(): void
    {
        $this->fakeGitHub();
        $this->check();

        $response = $this->app->make(BackupLock::class)->during(fn (): TestResponse => $this->install());

        $response->assertUnprocessable()->assertJsonPath('message', 'Cadangan sedang dibuat atau dipulihkan. Tunggu sampai selesai, lalu coba lagi.');
        $this->assertSame(['Chatbot-Setup-1.10.0.exe'], $this->files());
    }

    public function test_tidak_dipasang_selama_masih_ada_yang_bekerja(): void
    {
        $this->fakeGitHub();
        $this->check();
        $turn = $this->pendingTurn();
        $this->app->make(TurnRegistry::class)->start($turn);

        $this->install()->assertUnprocessable()->assertJsonPath('message', 'Masih ada percakapan yang bekerja. Tunggu sampai selesai, lalu coba lagi.');

        Http::assertSentCount(1);
        $this->assertSame([], $this->files());
    }

    public function test_pekerjaan_yang_dimulai_selama_mengunduh_tidak_dipotong(): void
    {
        $turn = $this->pendingTurn();
        $this->fakeGitHub(download: function () use ($turn) {
            $this->app->make(TurnRegistry::class)->start($turn);

            return Http::response(self::SETUP);
        });
        $this->check();

        $this->install()->assertUnprocessable();

        $this->assertSame(['Chatbot-Setup-1.10.0.exe'], $this->files());
    }

    public function test_aplikasi_dari_kode_sumber_hanya_diberi_tahu(): void
    {
        config(['chat.data_folder' => null]);
        $this->fakeGitHub();
        $this->check();

        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('update.can_install', false)->where('update.release.version', '1.10.0'));
        $this->install()->assertForbidden();
        $this->getJson('/panel/updates/progress')->assertForbidden();
        Http::assertSentCount(1);
    }

    public function test_tamu_tidak_bisa_memeriksa_atau_memasang(): void
    {
        Auth::logout();

        $this->check()->assertUnauthorized();
        $this->install()->assertUnauthorized();
        $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('update', null));
    }

    private function check(): TestResponse
    {
        return $this->postJson('/panel/updates/check');
    }

    private function install(): TestResponse
    {
        return $this->postJson('/panel/updates');
    }

    private function isDue(): bool
    {
        return $this->get('/')->inertiaProps('update.is_due');
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        return array_map(basename(...), File::glob($this->folder.'/pembaruan/*'));
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function fakeGitHub(array $changes = [], mixed $download = null): void
    {
        $release = [
            'tag_name' => 'v1.10.0',
            'draft' => false,
            'prerelease' => false,
            'body' => 'Perbaikan **penting**.',
            'published_at' => '2026-12-28T01:00:00Z',
            'assets' => [[
                'name' => 'Chatbot-Setup-1.10.0.exe',
                'size' => strlen(self::SETUP),
                'digest' => 'sha256:'.hash('sha256', self::SETUP),
                'browser_download_url' => self::DOWNLOADS.'v1.10.0/Chatbot-Setup-1.10.0.exe',
            ]],
        ];

        foreach ($changes as $key => $value) {
            data_set($release, $key, $value);
        }

        Http::fake([
            self::LATEST => Http::response($release),
            self::DOWNLOADS.'*' => $download ?? fn () => Http::response(self::SETUP),
        ]);
    }
}
