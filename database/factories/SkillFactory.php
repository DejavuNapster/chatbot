<?php

namespace Database\Factories;

use App\Models\Skill;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Skill>
 */
class SkillFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->words(3, true)),
            'when_to_use' => fake()->sentence(),
            'steps' => "1. Lihat isinya.\n2. Kerjakan.",
            'local_only' => false,
            'conversation_id' => null,
        ];
    }

    public function localOnly(): static
    {
        return $this->state(['local_only' => true]);
    }
}
