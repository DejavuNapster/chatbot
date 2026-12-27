<?php

namespace Tests\Concerns;

use App\Mcp\ToolCatalog;
use App\Models\ServerTool;
use App\Models\ToolServer;

trait MakesToolServers
{
    /**
     * Server MCP tiruan yang berjalan di proses sungguhan.
     *
     * @param  list<string>  $options
     * @param  array<string, mixed>  $attributes
     */
    protected function toolServer(array $options = [], array $attributes = []): ToolServer
    {
        return ToolServer::factory()->create([
            'name' => 'Tiruan',
            'command' => PHP_BINARY,
            'args' => ['-n', base_path('tests/Fixtures/server-mcp-tiruan.php'), ...$options],
            ...$attributes,
        ]);
    }

    /**
     * Server tiruan yang alatnya sudah diambil.
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function connectedServer(array $attributes = []): ToolServer
    {
        $server = $this->toolServer(attributes: $attributes);
        $this->assertTrue(app(ToolCatalog::class)->refresh($server), (string) $server->problem);

        return $server->refresh();
    }

    protected function serverTool(ToolServer $server, string $name): ServerTool
    {
        return $server->tools()->where('name', $name)->sole();
    }

    protected function runDirectly(ToolServer $server, string $name): void
    {
        $this->serverTool($server, $name)->update(['runs_directly' => true]);
    }
}
