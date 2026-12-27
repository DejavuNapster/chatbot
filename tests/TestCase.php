<?php

namespace Tests;

use App\Ai\LmStudio;
use App\Models\Provider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();

        // Tes tidak boleh menghubungi penyedia AI sungguhan.
        Http::preventStrayRequests();

        // Tes tidak bergantung pada browser yang terpasang di PC ini. Yang memerlukannya memakai FakesBrowser.
        config(['chat.browser.command' => '']);

        // Tes tidak boleh membaca atau memakai aplikasi yang sedang terbuka. Yang memerlukannya memakai FakesDesktop.
        config(['chat.desktop.enabled' => false]);

        // Kebanyakan tes tidak memerlukan keterangan khusus LM Studio. Yang memerlukannya memanggil useLmStudio().
        $this->app->instance(LmStudio::class, new class extends LmStudio
        {
            public function models(Provider $provider): array
            {
                return [];
            }
        });

        // Hampir semua halaman memerlukan login. Tes untuk tamu keluar dulu dengan Auth::logout().
        $this->actingAs(User::owner());
    }

    protected function useLmStudio(): void
    {
        $this->app->forgetInstance(LmStudio::class);
    }
}
