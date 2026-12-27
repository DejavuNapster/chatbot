<?php

namespace Tests\Feature;

use App\Models\ServerTool;
use App\Models\ToolServer;
use Tests\Concerns\MakesToolServers;
use Tests\TestCase;

class ServerInstallTest extends TestCase
{
    use MakesToolServers;

    public function test_isi_json_diperiksa_tanpa_disimpan(): void
    {
        $json = json_encode(['mcpServers' => [
            'github' => ['command' => 'npx', 'args' => ['-y', 'server-github'], 'env' => ['GITHUB_TOKEN' => '${GITHUB_TOKEN}']],
            'lama' => ['type' => 'sse', 'url' => 'https://contoh.com/sse'],
        ]]);

        $this->postJson('/tools/preview', ['json' => $json])->assertOk()->assertExactJson(['servers' => [
            [
                'name' => 'github', 'transport' => 'program', 'command' => 'npx', 'args' => ['-y', 'server-github'], 'folder' => null,
                'env' => [['name' => 'GITHUB_TOKEN', 'value' => '${GITHUB_TOKEN}']], 'problem' => null,
            ],
            ['name' => 'lama', 'problem' => 'Server jenis SSE lama belum didukung.'],
        ]]);

        $this->assertDatabaseEmpty('tool_servers');
    }

    public function test_json_yang_tidak_bisa_dibaca_atau_tanpa_server_ditolak(): void
    {
        $this->postJson('/tools/preview', ['json' => '{"mcpServers": {'])->assertJsonValidationErrors(['json' => 'JSON ini tidak bisa dibaca']);
        $this->postJson('/tools/preview', ['json' => '{"mcpServers": {}}'])->assertJsonValidationErrors(['json' => 'Tidak ada server']);
    }

    public function test_server_dipasang_dan_alatnya_langsung_diambil(): void
    {
        $response = $this->postJson('/tools/install', $this->details())->assertCreated();

        $server = ToolServer::query()->sole();
        $this->assertNotNull($server->connected_at);
        $this->assertTrue($server->is_active);
        $this->assertSame(['TOKEN' => 'rahasia-1'], $server->env);
        $this->assertGreaterThan(0, $server->tools()->count());
        $response->assertExactJson(['name' => 'Tiruan', 'tools' => $server->tools()->count()]);
        // Persetujuan di kartu hanya untuk menjalankan servernya, bukan untuk setiap alatnya.
        $this->assertSame(0, ServerTool::query()->where('runs_directly', true)->count());
    }

    public function test_server_yang_gagal_dijalankan_tidak_disimpan(): void
    {
        $this->postJson('/tools/install', $this->details(['command' => 'program-yang-tidak-ada-xyz', 'args' => []]))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Program "program-yang-tidak-ada-xyz" tidak ditemukan. Pastikan sudah terpasang, atau tulis alamat lengkapnya.');

        $this->assertDatabaseEmpty('tool_servers');
    }

    public function test_nama_yang_sudah_dipakai_ditolak_tanpa_mengubah_server_lama(): void
    {
        $lama = $this->toolServer(attributes: ['env' => ['TOKEN' => 'lama']]);

        $this->postJson('/tools/install', $this->details(['name' => 'tiruan']))->assertJsonValidationErrors(['name' => 'Sudah ada server']);

        $this->assertSame(['TOKEN' => 'lama'], $lama->refresh()->env);
        $this->assertDatabaseCount('tool_servers', 1);
    }

    public function test_isian_contoh_harus_diganti_dulu(): void
    {
        $this->postJson('/tools/install', $this->details(['env' => [['name' => 'TOKEN', 'value' => '${TOKEN}']]]))->assertUnprocessable();

        $this->assertDatabaseEmpty('tool_servers');
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private function details(array $changes = []): array
    {
        return [
            'name' => 'Tiruan', 'transport' => 'program', 'command' => PHP_BINARY,
            'args' => ['-n', base_path('tests/Fixtures/server-mcp-tiruan.php')], 'folder' => '',
            'env' => [['name' => 'TOKEN', 'value' => 'rahasia-1']], 'local_only' => false, ...$changes,
        ];
    }
}
