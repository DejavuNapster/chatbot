<?php

namespace Database\Factories;

use App\Models\Folder;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Folder>
 */
class FolderFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ucfirst(fake()->unique()->word()),
            'path' => 'D:\\'.fake()->unique()->uuid(),
            'can_write' => false,
            'local_only' => false,
        ];
    }

    public function writable(): static
    {
        return $this->state(['can_write' => true]);
    }

    public function localOnly(): static
    {
        return $this->state(['local_only' => true]);
    }
}
