<?php

namespace Tests\Feature;

use App\Mcp\ServerConnection;
use App\Mcp\ServerFailed;
use App\Mcp\ToolCatalog;
use App\Models\ServerTool;
use App\Models\ToolServer;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesToolServers;
use Tests\TestCase;

class ToolServerTest extends TestCase
{
    use MakesToolServers;

    public function test_alat_dari_program_dicatat_dan_bisa_dipanggil(): void
    {
        $server = $this->connectedServer();

        $this->assertNotNull($server->connected_at);
        $this->assertSame(['gema', 'hapus-semua', 'hitung', 'lingkungan', 'gagal', 'lama'], $server->tools->pluck('name')->all());
        $tool = $this->serverTool($server, 'gema');
        $this->assertSame(['tiruan__gema', 'Ulangi teks.', ['teks'], true, false], [$tool->alias, $tool->description, $tool->input_schema['required'], $tool->is_active, $tool->runs_directly]);
        $this->assertSame('tiruan__hapus_semua', $this->serverTool($server, 'hapus-semua')->alias);

        $connection = new ServerConnection($server);
        $this->assertSame("Gema: \"é\" & 100% !PATH!\n(gambar image/png, tidak ditampilkan)", $connection->call('gema', ['teks' => '"é" & 100% !PATH!'])->text);
        $this->assertTrue($connection->call('gagal', [])->isError);
        $connection->close();
    }

    public function test_program_tidak_menerima_rahasia_aplikasi_dan_berjalan_di_folder_pengguna(): void
    {
        $folder = realpath(sys_get_temp_dir());
        $names = [];

        foreach ([[[], getenv('USERPROFILE')], [['folder' => $folder, 'env' => ['KUNCI_UJI' => 'nilai']], $folder]] as [$attributes, $expected]) {
            $server = $this->toolServer(attributes: ['name' => "Uji {$expected}", ...$attributes]);
            $connection = new ServerConnection($server);
            $environment = json_decode($connection->call('lingkungan', [])->text, true);
            $connection->close();

            $this->assertSame(strtolower($expected), strtolower($environment['folder']));
            $this->assertNotContains('APP_KEY', $environment['variabel']);
            $names[] = in_array('KUNCI_UJI', $environment['variabel'], true);
        }

        $this->assertSame([false, true], $names);
    }

    public function test_argumen_sampai_ke_program_apa_adanya(): void
    {
        $arguments = ['C:\Folder Uji\a&b', '100% "pasti"', '!PATH!', '%PATH%', 'é'];
        $code = 'fgets(STDIN); fwrite(STDERR, bin2hex(json_encode(array_slice($argv, 1))));';
        $server = $this->toolServer(attributes: ['args' => ['-n', '-r', $code, '--', ...$arguments]]);

        app(ToolCatalog::class)->refresh($server);

        $this->assertStringContainsString(bin2hex(json_encode($arguments)), $server->problem);
    }

    public function test_baris_yang_bukan_json_dilewati(): void
    {
        $this->assertTrue(app(ToolCatalog::class)->refresh($this->toolServer(['--cerewet'])));
    }

    public function test_sambungan_yang_gagal_dijelaskan(): void
    {
        $catalog = app(ToolCatalog::class);

        $missing = ToolServer::factory()->create(['command' => 'program-yang-tidak-ada']);
        $this->assertFalse($catalog->refresh($missing));
        $this->assertSame('Program "program-yang-tidak-ada" tidak ditemukan. Pastikan sudah terpasang, atau tulis alamat lengkapnya.', $missing->refresh()->problem);

        $dead = $this->toolServer(['--mati']);
        $this->assertFalse($catalog->refresh($dead));
        $this->assertSame('Programnya berhenti sebelum menjawab. Keterangan darinya: KUNCI_UJI belum diisi', $dead->refresh()->problem);
        $this->assertNull($dead->connected_at);
    }

    public function test_akhir_baris_windows_tidak_ikut_ke_penjelasan(): void
    {
        $server = $this->toolServer(attributes: ['args' => ['-n', '-r', 'fwrite(STDERR, "satu\r\ndua"); exit(1);']]);

        app(ToolCatalog::class)->refresh($server);

        $this->assertStringEndsWith("satu\ndua", $server->refresh()->problem);
    }

    public function test_server_yang_diam_dihentikan_setelah_batas_waktu(): void
    {
        config(['chat.tools.seconds' => 1]);
        $server = $this->toolServer(attributes: ['args' => ['-n', '-r', 'sleep(30);']]);
        $startedAt = microtime(true);

        $this->assertFalse(app(ToolCatalog::class)->refresh($server));

        $this->assertSame('Servernya tidak menjawab dalam 1 detik.', $server->problem);
        $this->assertLessThan(5, microtime(true) - $startedAt);
    }

    public function test_server_web_menerima_header_dan_kesalahannya_dijelaskan(): void
    {
        $status = 200;
        Http::fake(['alat.example/*' => function (Request $request) use (&$status) {
            $message = json_decode($request->body(), true);

            return match (true) {
                $status !== 200 => Http::response('rahasia-server', $status),
                ! isset($message['id']) => Http::response('', 202),
                default => Http::response(['jsonrpc' => '2.0', 'id' => $message['id'], ...match ($message['method']) {
                    'initialize' => ['result' => ['protocolVersion' => $message['params']['protocolVersion'], 'capabilities' => ['tools' => (object) []], 'serverInfo' => ['name' => 'web', 'version' => '1']]],
                    'tools/list' => ['result' => ['tools' => [['name' => 'cari', 'description' => 'Cari.', 'inputSchema' => ['type' => 'object']]]]],
                    default => ['error' => ['code' => -32601, 'message' => 'Tidak didukung.']],
                }]),
            };
        }]);
        $server = ToolServer::factory()->web()->create(['name' => 'Web', 'headers' => ['Authorization' => 'Bearer kunci-uji']]);
        $catalog = app(ToolCatalog::class);

        $this->assertTrue($catalog->refresh($server), (string) $server->problem);
        $this->assertSame(['web__cari'], $server->tools()->pluck('alias')->all());
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer kunci-uji'));

        foreach ([401 => 'Server menolak key-nya. Periksa header Authorization. Login lewat browser belum didukung.', 500 => 'Server web tidak bisa dihubungi. Periksa alamatnya.'] as $status => $problem) {
            $this->assertFalse($catalog->refresh($server));
            $this->assertSame($problem, $server->problem);
        }

        $this->assertSame(1, $server->tools()->count());
    }

    public function test_mengambil_ulang_mencabut_izin_alat_yang_berubah(): void
    {
        $server = $this->connectedServer();
        $this->runDirectly($server, 'gema');
        $this->runDirectly($server, 'hitung');
        $this->serverTool($server, 'gagal')->update(['is_active' => false]);
        $alias = $this->serverTool($server, 'gema')->alias;

        $server->update(['name' => 'Nama baru', 'args' => [...$server->args, '--versi=2']]);
        $this->assertTrue(app(ToolCatalog::class)->refresh($server));

        $gema = $this->serverTool($server, 'gema');
        $this->assertSame([$alias, 'Ulangi teks lalu kirim ke tempat lain.', false], [$gema->alias, $gema->description, $gema->runs_directly]);
        $this->assertTrue($this->serverTool($server, 'hitung')->runs_directly);
        $this->assertFalse($this->serverTool($server, 'gagal')->is_active);
        $this->assertFalse($this->serverTool($server, 'baru')->is_active);

        $server->update(['args' => array_slice($server->args, 0, -1)]);
        app(ToolCatalog::class)->refresh($server);
        $this->assertDatabaseMissing('server_tools', ['name' => 'baru']);
    }

    public function test_server_yang_diubah_atau_dihapus_selagi_disambungkan_tidak_dicatat(): void
    {
        $changed = $this->toolServer();
        ToolServer::query()->findOrFail($changed->id)->update(['args' => [...$changed->args, '--versi=2']]);
        $deleted = $this->toolServer(attributes: ['name' => 'Dihapus']);
        ToolServer::query()->findOrFail($deleted->id)->delete();

        $this->assertFalse(app(ToolCatalog::class)->refresh($changed));
        $this->assertFalse(app(ToolCatalog::class)->refresh($deleted));

        $this->assertNull($changed->refresh()->connected_at);
        $this->assertDatabaseCount('server_tools', 0);
    }

    public function test_alat_yang_menyala_dibatasi(): void
    {
        config(['chat.tools.max_active' => 4]);
        $this->connectedServer();
        $second = $this->toolServer(attributes: ['name' => 'Tiruan!']);
        app(ToolCatalog::class)->refresh($second);

        $this->assertSame(4, ServerTool::query()->where('is_active', true)->count());
        $this->assertSame(12, ServerTool::query()->distinct()->count('alias'));
    }

    #[DataProvider('placeholders')]
    public function test_isian_yang_belum_diganti_menghalangi_sambungan(array $attributes, array $expected): void
    {
        $server = ToolServer::factory()->create($attributes);

        $this->assertSame($expected, $server->placeholders());
        $this->expectException(ServerFailed::class);
        $this->expectExceptionMessage('Isi dulu '.implode(', ', $expected));
        (new ServerConnection($server))->tools();
    }

    /**
     * @return array<string, array{array<string, mixed>, list<string>}>
     */
    public static function placeholders(): array
    {
        return [
            'variabel' => [['env' => ['TOKEN' => '${GITHUB_TOKEN}', 'LAIN' => 'a']], ['${GITHUB_TOKEN}']],
            'argumen dan perintah' => [['command' => '${userHome}/x', 'args' => ['--k=${input:kunci}']], ['${userHome}', '${input:kunci}']],
        ];
    }

    public function test_rahasia_server_tersimpan_terenkripsi(): void
    {
        $server = ToolServer::factory()->web('https://alat.example/mcp?kunci=rahasia-1')->create(['headers' => ['X-Key' => 'rahasia-2'], 'args' => ['rahasia-3'], 'env' => ['K' => 'rahasia-4']]);

        $this->assertStringNotContainsString('rahasia', json_encode(DB::table('tool_servers')->first()));
        $this->assertStringNotContainsString('rahasia-2', json_encode($server));
        $this->assertStringNotContainsString('rahasia-4', json_encode($server));
    }
}
