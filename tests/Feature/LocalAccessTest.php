<?php

namespace Tests\Feature;

use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class LocalAccessTest extends TestCase
{
    public function test_pc_ini_bisa_membuka_aplikasi_tanpa_login(): void
    {
        $this->get('http://chatbot.test/')->assertOk();
        $this->get('http://chatbot.test/')->assertOk();

        $this->assertSame(1, User::query()->count());
    }

    /**
     * @param  array<string, string>  $server
     */
    #[DataProvider('aksesDariLuar')]
    public function test_akses_dari_luar_ditolak(string $url, array $server): void
    {
        $this->call('GET', $url, server: $server)->assertForbidden();
    }

    public static function aksesDariLuar(): array
    {
        return [
            'alamat jaringan lokal' => ['http://chatbot.test/', ['REMOTE_ADDR' => '192.168.1.20']],
            'nama host asing' => ['http://jahat.example/', ['REMOTE_ADDR' => '127.0.0.1']],
            'header penerusan palsu' => ['http://chatbot.test/', ['REMOTE_ADDR' => '203.0.113.5', 'HTTP_X_FORWARDED_FOR' => '127.0.0.1']],
        ];
    }
}
