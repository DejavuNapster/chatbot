<?php

namespace Database\Factories;

use App\Ai\ProviderDriver;
use App\Models\Provider;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Provider>
 */
class ProviderFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'LM Studio',
            'driver' => ProviderDriver::OpenAiCompatible,
            'url' => 'http://localhost:1234/v1',
            'api_key' => null,
            'is_active' => true,
            'is_local' => true,
        ];
    }

    public function cloud(ProviderDriver $driver, string $key = 'sk-rahasia'): static
    {
        return $this->state([
            'name' => $driver->label(),
            'driver' => $driver,
            'url' => null,
            'api_key' => $key,
            'is_local' => false,
        ]);
    }
}
