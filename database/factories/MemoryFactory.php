<?php

namespace Database\Factories;

use App\Models\Memory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Memory>
 */
class MemoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'text' => fake()->unique()->sentence(),
            'local_only' => false,
            'conversation_id' => null,
        ];
    }

    public function localOnly(): static
    {
        return $this->state(['local_only' => true]);
    }
}
