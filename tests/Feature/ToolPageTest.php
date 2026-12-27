<?php

namespace Tests\Feature;

use App\Mcp\ToolTransport;
use App\Models\ToolServer;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\MakesToolServers;
use Tests\TestCase;

class ToolPageTest extends TestCase
{
    use MakesToolServers;

    private const PROGRAM = ['name' => 'Berkas', 'transport' => 'program', 'command' => 'npx', 'args' => ['-y', 'server berkas'], 'env' => [['name' => 'TOKEN', 'value' => 'rahasia-1']]];

    private const WEB = ['name' => 'Cari', 'transport' => 'web', 'url' => 'https://alat.example/mcp', 'headers' => [['name' => 'Authorization', 'value' => 'Bearer rahasia-2']]];

    public function test_server_ditulis_sendiri_tanpa_dijalankan_dan_rahasianya_tidak_dikirim_ke_browser(): void
    {
        $this->post('/tools', self::PROGRAM)->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/tools', [...self::WEB, 'local_only' => true])->assertSessionHasNoErrors();

        $response = $this->get('/tools')->assertInertia(fn (Assert $page) => $page
            ->component('Tools')
            ->where('limit', 40)
            ->where('servers.0.name', 'Berkas')
            ->where('servers.0.command_line', 'npx -y "server berkas"')
            ->where('servers.0.env', [['name' => 'TOKEN', 'value' => null]])
            ->where('servers.0.is_connected', false)
            ->where('servers.0.tools', [])
            ->where('servers.1.url', 'https://alat.example/mcp')
            ->where('servers.1.headers', [['name' => 'Authorization', 'value' => null]])
            ->where('servers.1.local_only', true));

        $response->assertDontSee('rahasia-');
        $this->assertSame(['TOKEN' => 'rahasia-1'], ToolServer::query()->first()->env);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    #[DataProvider('mistakes')]
    public function test_server_yang_tidak_sah_ditolak(array $input, string $field, string $message): void
    {
        ToolServer::factory()->create(['name' => 'Sudah Ada']);

        $this->post('/tools', $input)->assertSessionHasErrors([$field => $message]);
        $this->assertDatabaseCount('tool_servers', 1);
    }

    /**
     * @return array<string, array{array<string, mixed>, string, string}>
     */
    public static function mistakes(): array
    {
        return [
            'tanpa nama' => [[...self::PROGRAM, 'name' => ' '], 'name', 'Isi nama servernya.'],
            'nama sama' => [[...self::PROGRAM, 'name' => 'sudah ada'], 'name', 'Sudah ada server dengan nama ini.'],
            'tanpa program' => [[...self::PROGRAM, 'command' => ''], 'command', 'Isi programnya, misalnya npx.'],
            'folder tidak ada' => [[...self::PROGRAM, 'folder' => 'C:\tidak-ada-123'], 'folder', 'Folder ini tidak ditemukan.'],
            'nama variabel salah' => [[...self::PROGRAM, 'env' => [['name' => 'A B', 'value' => 'x']]], 'env.0.name', 'Nama variabel hanya boleh berisi huruf, angka, dan garis bawah.'],
            'tanpa alamat' => [[...self::WEB, 'url' => ''], 'url', 'Isi alamat servernya.'],
            'alamat tidak terenkripsi' => [[...self::WEB, 'url' => 'http://alat.example/mcp'], 'url', 'Alamat harus diawali https://, kecuali server di PC ini.'],
            'header berisi baris baru' => [[...self::WEB, 'headers' => [['name' => 'X-Key', 'value' => "a\nHost: b"]]], 'headers.0.value', 'Isi header tidak boleh berisi baris baru.'],
        ];
    }

    public function test_server_di_pc_ini_boleh_tanpa_https(): void
    {
        $this->post('/tools', [...self::WEB, 'url' => 'http://127.0.0.1:8123/mcp'])->assertSessionHasNoErrors();
    }

    public function test_mengubah_sambungan_membatalkan_persetujuan_sedangkan_mengubah_nama_tidak(): void
    {
        $server = $this->connectedServer(['env' => ['TOKEN' => 'rahasia-1', 'LAMA' => 'x']]);
        $this->runDirectly($server, 'gema');
        $input = ['name' => 'Nama baru', 'transport' => 'program', 'command' => $server->command, 'args' => $server->args, 'env' => [['name' => 'TOKEN', 'value' => ''], ['name' => 'LAMA', 'value' => null]]];

        $this->patch("/tools/{$server->id}", $input)->assertSessionHasNoErrors();
        $server->refresh();
        $this->assertSame(['Nama baru', ['TOKEN' => 'rahasia-1', 'LAMA' => 'x']], [$server->name, $server->env]);
        $this->assertNotNull($server->connected_at);
        $this->assertTrue($this->serverTool($server, 'gema')->runs_directly);

        $this->patch("/tools/{$server->id}", [...$input, 'env' => [['name' => 'TOKEN', 'value' => 'rahasia-2']]])->assertSessionHasNoErrors();
        $server->refresh();
        $this->assertSame(['TOKEN' => 'rahasia-2'], $server->env);
        $this->assertNull($server->connected_at);
        $this->assertFalse($this->serverTool($server, 'gema')->runs_directly);

        $this->patch("/tools/{$server->id}", ['is_active' => false, 'local_only' => true])->assertSessionHasNoErrors();
        $this->assertSame([false, true], [$server->refresh()->is_active, $server->local_only]);
    }

    public function test_alat_diambil_lalu_diatur_satu_per_satu(): void
    {
        config(['chat.tools.max_active' => 6]);
        $server = $this->toolServer();

        $this->post("/tools/{$server->id}/connect")->assertRedirect()->assertSessionHas('notice', 'Tiruan tersambung dengan 6 alat.');
        $this->get('/tools')->assertInertia(fn (Assert $page) => $page
            ->where('servers.0.is_connected', true)
            ->has('servers.0.tools', 6)
            ->where('servers.0.tools.1.name', 'hapus-semua')
            ->where('servers.0.tools.1.hints', ['bisa menghapus atau mengubah'])
            ->where('servers.0.tools.1.is_active', true)
            ->where('servers.0.tools.1.runs_directly', false));

        $tool = $this->serverTool($server, 'gema');
        $this->patch("/server-tools/{$tool->id}", ['runs_directly' => true])->assertSessionHasNoErrors();
        $this->patch("/server-tools/{$tool->id}", ['is_active' => false])->assertSessionHasNoErrors();
        $this->assertSame([false, true], [$tool->refresh()->is_active, $tool->runs_directly]);

        config(['chat.tools.max_active' => 5]);
        $this->patch("/server-tools/{$tool->id}", ['is_active' => true])->assertSessionHas('problem', 'Sudah 5 alat menyala. Matikan yang tidak dipakai dulu.');
        $this->assertFalse($tool->refresh()->is_active);

        $this->delete("/tools/{$server->id}")->assertRedirect();
        $this->assertDatabaseEmpty('server_tools');
    }

    public function test_sambungan_yang_gagal_ditampilkan(): void
    {
        $server = $this->toolServer(['--mati']);

        $this->post("/tools/{$server->id}/connect")->assertRedirect();

        $this->get('/tools')->assertInertia(fn (Assert $page) => $page
            ->where('servers.0.is_connected', false)
            ->where('servers.0.problem', 'Programnya berhenti sebelum menjawab. Keterangan darinya: KUNCI_UJI belum diisi'));
    }

    public function test_impor_json_dari_beberapa_aplikasi(): void
    {
        ToolServer::factory()->create(['name' => 'sudah-ada']);
        $json = json_encode(['mcpServers' => [
            'berkas' => ['type' => 'stdio', 'command' => 'npx', 'args' => ['-y', 'server-berkas', 5], 'env' => ['TOKEN' => '${GITHUB_TOKEN}', 'ANGKA' => 7], 'cwd' => sys_get_temp_dir()],
            'cari' => ['type' => 'http', 'url' => 'https://alat.example/mcp', 'headers' => ['Authorization' => 'Bearer ${input:kunci}'], 'disabled' => true],
            'sudah-ada' => ['command' => 'npx'],
            'lama' => ['type' => 'sse', 'url' => 'https://alat.example/sse'],
            'kosong' => ['args' => []],
            'http' => ['url' => 'http://alat.example/mcp'],
        ]]);

        $this->post('/tools/import', ['json' => $json])->assertSessionHasNoErrors()
            ->assertSessionHas('notice', '2 server ditambahkan. Periksa perintahnya, lalu jalankan satu per satu.')
            ->assertSessionHas('problem', implode(' ', [
                'sudah-ada: Sudah ada server dengan nama ini.',
                'lama: Server jenis SSE lama belum didukung.',
                'kosong: Isi programnya, misalnya npx.',
                'http: Alamat harus diawali https://, kecuali server di PC ini.',
            ]));

        [$berkas, $cari] = ToolServer::query()->where('name', '!=', 'sudah-ada')->orderBy('id')->get()->all();
        $this->assertSame([ToolTransport::Program, ['-y', 'server-berkas', '5'], ['TOKEN' => '${GITHUB_TOKEN}', 'ANGKA' => '7'], sys_get_temp_dir(), null], [$berkas->transport, $berkas->args, $berkas->env, $berkas->folder, $berkas->connected_at]);
        $this->assertSame([ToolTransport::Web, false, ['Authorization' => 'Bearer ${input:kunci}']], [$cari->transport, $cari->is_active, $cari->headers]);
        $this->get('/tools')->assertInertia(fn (Assert $page) => $page
            ->where('servers.1.env', [['name' => 'TOKEN', 'value' => '${GITHUB_TOKEN}'], ['name' => 'ANGKA', 'value' => null]])
            ->where('servers.1.placeholders', ['${GITHUB_TOKEN}']));
    }

    public function test_impor_menerima_bentuk_vs_code_dan_daftar_langsung(): void
    {
        $this->post('/tools/import', ['json' => '{"servers": {"satu": {"command": "npx"}}, "inputs": []}'])->assertSessionHasNoErrors();
        $this->post('/tools/import', ['json' => "\u{FEFF}{\"dua\": {\"command\": \"npx\"}}"])->assertSessionHasNoErrors();

        $this->assertSame(['satu', 'dua'], ToolServer::query()->orderBy('id')->pluck('name')->all());
    }

    #[DataProvider('wrongJson')]
    public function test_json_yang_tidak_bisa_dipakai_dijelaskan(string $json, string $message): void
    {
        $this->post('/tools/import', ['json' => $json])->assertSessionHasErrors(['json' => $message]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function wrongJson(): array
    {
        return [
            'kosong' => ['', 'Tempel isi JSON-nya dulu.'],
            'rusak' => ['{"mcpServers": {', 'JSON ini tidak bisa dibaca. Periksa koma dan tanda kurungnya.'],
            'tanpa server' => ['{"mcpServers": {}}', 'Tidak ada server di JSON ini.'],
            'bukan daftar server' => ['{"nama": "x"}', 'Tidak ada server di JSON ini.'],
        ];
    }
}
