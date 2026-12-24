<?php

namespace Database\Factories;

use App\Models\Provider;
use App\Models\ProviderModel;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProviderModel>
 */
class ProviderModelFactory extends Factory
{
    public function definition(): array
    {
        return [
            'provider_id' => Provider::factory(),
            'model' => fake()->unique()->slug(2),
            'supports_images' => false,
            'is_enabled' => true,
            'is_default' => false,
        ];
    }

    public function vision(): static
    {
        return $this->state(['supports_images' => true]);
    }
}
