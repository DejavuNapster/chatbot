<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Models\Conversation;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\RunsTurns;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RunsTurns;

    private const PASSWORD = 'rahasia-saya';

    protected function setUp(): void
    {
        parent::setUp();

        Auth::logout();
    }

    /** Alamat baru yang lupa dilindungi membuat tes ini gagal. */
    public function test_semua_alamat_selain_login_menolak_tamu(): void
    {
        $open = ['login', 'login.store', 'login.create', 'storage.local', 'storage.local.upload'];
        $routes = collect(Route::getRoutes()->getRoutes())->reject(fn ($route): bool => in_array($route->getName(), $open, true) || $route->uri() === 'up');

        $this->assertGreaterThan(40, $routes->count());

        foreach ($routes as $route) {
            $this->assertContains('auth', $route->gatherMiddleware(), $route->uri());
            $this->assertContains('auth.session', $route->gatherMiddleware(), $route->uri());
        }
    }

    public function test_tamu_diarahkan_ke_login_dan_permintaan_data_ditolak(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/settings')->assertRedirect('/login');
        $this->get('/storage/uploads/contoh.txt')->assertForbidden();
        $this->postJson('/turns', ['text' => 'Halo'])->assertUnauthorized();
        $this->getJson('/settings/accounts/claude-subscription')->assertUnauthorized();
    }

    public function test_pertama_kali_dibuka_pengguna_membuat_akun_dan_data_lamanya_tetap_ada(): void
    {
        $conversation = $this->pendingTurn('Percakapan lama')->conversationId;
        $this->get('/login')->assertInertia(fn (Assert $page) => $page->component('Login')->where('isNew', true));

        $this->post('/login/create', ['name' => '  Budi  Santoso ', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD])->assertRedirect('/');

        $this->assertAuthenticatedAs(User::query()->sole());
        $this->assertNotSame(self::PASSWORD, User::query()->sole()->password);
        $this->get("/c/{$conversation}")->assertInertia(fn (Assert $page) => $page
            ->where('conversation.title', Conversation::query()->sole()->title)
            ->where('user', ['name' => 'Budi Santoso']));
    }

    /**
     * @param  array<string, string>  $input
     */
    #[DataProvider('invalidAccounts')]
    public function test_akun_yang_tidak_lengkap_ditolak(array $input, string $field, string $message): void
    {
        $this->post('/login/create', ['name' => 'Budi', 'password' => self::PASSWORD, 'password_confirmation' => self::PASSWORD, ...$input])
            ->assertSessionHasErrors([$field => $message]);

        $this->assertFalse(Setting::hasAccount());
        $this->assertGuest();
    }

    /**
     * @return array<string, array{array<string, string>, string, string}>
     */
    public static function invalidAccounts(): array
    {
        return [
            'tanpa nama' => [['name' => ' '], 'name', 'Isi nama Anda.'],
            'nama terlalu panjang' => [['name' => str_repeat('a', 51)], 'name', 'Nama maksimal 50 huruf.'],
            'sandi pendek' => [['password' => '1234567', 'password_confirmation' => '1234567'], 'password', 'Kata sandi minimal 8 huruf.'],
            'sandi tidak sama' => [['password_confirmation' => 'lain-lagi'], 'password', 'Kedua kata sandi tidak sama.'],
        ];
    }

    public function test_akun_hanya_bisa_dibuat_sekali(): void
    {
        $this->createAccount();

        $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('isNew', false));
        $this->post('/login/create', ['name' => 'Orang lain', 'password' => 'sandi-orang-lain', 'password_confirmation' => 'sandi-orang-lain'])->assertForbidden();

        $this->assertSame('Budi', User::query()->sole()->name);
        $this->assertGuest();
    }

    public function test_login_tanpa_membedakan_huruf_besar_lalu_kembali_ke_alamat_semula(): void
    {
        $this->createAccount();
        $this->get('/memories');

        $this->post('/login', ['name' => ' bUDI ', 'password' => self::PASSWORD])->assertRedirect('/memories');

        $this->assertAuthenticated();
        $this->get('/login')->assertRedirect('/');
    }

    public function test_kesalahan_login_tidak_menunjukkan_bagian_yang_salah(): void
    {
        $this->createAccount();

        $this->post('/login', ['name' => 'Budi', 'password' => 'salah'])->assertSessionHasErrors(['name' => 'Nama atau kata sandi salah.']);
        $this->post('/login', ['name' => 'Bukan Budi', 'password' => self::PASSWORD])->assertSessionHasErrors(['name' => 'Nama atau kata sandi salah.']);

        $this->assertGuest();
    }

    public function test_login_ditahan_semenit_setelah_lima_kali_salah(): void
    {
        $this->createAccount();

        foreach (range(1, 5) as $attempt) {
            $this->post('/login', ['name' => "Nama {$attempt}", 'password' => 'salah']);
        }

        $this->post('/login', ['name' => 'Budi', 'password' => self::PASSWORD])->assertSessionHasErrors('name');
        $this->assertStringContainsString('Terlalu banyak percobaan', session('errors')->first('name'));
        $this->assertGuest();

        $this->travel(61)->seconds();
        $this->post('/login', ['name' => 'Budi', 'password' => self::PASSWORD]);
        $this->assertAuthenticated();
    }

    public function test_login_sebelum_akun_dibuat_selalu_ditolak(): void
    {
        $this->post('/login', ['name' => User::owner()->name, 'password' => 'password'])->assertSessionHasErrors('name');

        $this->assertGuest();
    }

    public function test_keluar_mengakhiri_sesi(): void
    {
        $this->createAccount();
        $this->post('/login', ['name' => 'Budi', 'password' => self::PASSWORD]);
        $session = session()->getId();

        $this->post('/logout')->assertRedirect('/login');

        $this->assertGuest();
        $this->assertNotSame($session, session()->getId());
    }

    public function test_halaman_login_tetap_ditolak_dari_luar_pc_ini(): void
    {
        $this->call('GET', '/login', server: ['REMOTE_ADDR' => '192.168.1.20'])->assertForbidden();
    }

    public function test_mengatur_ulang_akun_tidak_mengubah_data_lain(): void
    {
        $this->createAccount();
        $this->pendingTurn('Percakapan lama');
        $question = fn () => $this->artisan('account:reset');

        $question()->expectsConfirmation('Lanjutkan?', 'no')->assertSuccessful();
        $this->assertTrue(Setting::hasAccount());

        $question()->expectsConfirmation('Lanjutkan?', 'yes')->assertSuccessful();
        $this->post('/login', ['name' => 'Budi', 'password' => self::PASSWORD])->assertSessionHasErrors('name');
        $this->get('/login')->assertInertia(fn (Assert $page) => $page->where('isNew', true));
        $this->assertDatabaseCount('agent_conversations', 1);
    }

    private function createAccount(): void
    {
        User::owner()->update(['name' => 'Budi', 'password' => self::PASSWORD]);
        Setting::markAccountCreated();
    }
}
