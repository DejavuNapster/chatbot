<?php

namespace Database\Factories;

use App\Mcp\ToolTransport;
use App\Models\ToolServer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ToolServer>
 */
class ToolServerFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->word()),
            'transport' => ToolTransport::Program,
            'command' => 'npx',
            'args' => ['-y', 'server-contoh'],
            'env' => [],
        ];
    }

    public function web(string $url = 'https://alat.example/mcp'): static
    {
        return $this->state(['transport' => ToolTransport::Web, 'command' => null, 'args' => null, 'env' => null, 'url' => $url, 'headers' => []]);
    }
}
