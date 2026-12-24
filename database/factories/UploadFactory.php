<?php

namespace Database\Factories;

use App\Models\Upload;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Upload>
 */
class UploadFactory extends Factory
{
    public function definition(): array
    {
        return [
            'original_name' => 'laporan.txt',
            'path' => 'uploads/'.Str::uuid().'.txt',
            'mime' => 'text/plain',
            'size' => 12,
            'kind' => Upload::DOCUMENT,
            'extracted_text' => 'Isi laporan.',
            'is_truncated' => false,
        ];
    }

    public function image(string $name = 'foto.png'): static
    {
        return $this->state([
            'original_name' => $name,
            'path' => 'uploads/'.Str::uuid().'.png',
            'mime' => 'image/png',
            'kind' => Upload::IMAGE,
            'extracted_text' => null,
        ]);
    }
}
