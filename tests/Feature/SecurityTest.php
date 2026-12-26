<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Vite;
use Inertia\DevTools\DevTools;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SecurityTest extends TestCase
{
    public function test_rekaman_pengembangan_mati_walaupun_mode_aplikasinya_lokal(): void
    {
        $this->app['env'] = 'local';

        $this->assertFalse(DevTools::enabled());
    }

    public function test_setiap_jawaban_membawa_aturan_keamanan_browser(): void
    {
        Auth::logout();

        foreach (['/login', '/', '/alamat-yang-tidak-ada', '/up'] as $url) {
            $response = $this->get($url)
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'same-origin');

            $policy = $response->headers->get('Content-Security-Policy');
            $this->assertStringContainsString("default-src 'self'", $policy);
            $this->assertStringContainsString("frame-ancestors 'none'", $policy);
            $this->assertStringNotContainsString("script-src 'unsafe", $policy);
        }

        $this->get('http://situs-lain.test/login')->assertForbidden()->assertHeader('X-Frame-Options', 'DENY');
    }

    public function test_server_pengembangan_vite_tidak_diblokir(): void
    {
        Vite::shouldReceive('isRunningHot')->andReturnTrue();

        $this->get('/up')->assertHeader('X-Frame-Options', 'DENY')->assertHeaderMissing('Content-Security-Policy');
    }

    public function test_halaman_obrolan_tidak_disimpan_browser(): void
    {
        $this->assertStringContainsString('no-store', $this->get('/')->headers->get('Cache-Control'));
    }

    /** Tanpa ini, tombol Kembali menampilkan lagi obrolan yang tadi dibuka. */
    public function test_riwayat_browser_tidak_bisa_dibaca_setelah_keluar(): void
    {
        $this->assertTrue($this->get('/')->inertiaPage()['encryptHistory']);

        $this->post('/logout')->assertRedirect('/login');

        $this->assertTrue($this->get('/login')->assertInertia(fn (Assert $page) => $page->component('Login'))->inertiaPage()['clearHistory']);
    }
}
