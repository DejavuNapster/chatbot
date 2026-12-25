<?php

namespace App\Ai\Tools;

use App\Skills\TurnSkills;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class UseSkill implements Tool
{
    public function __construct(private readonly TurnSkills $turn) {}

    public function name(): string
    {
        return 'pakai_skill';
    }

    public function description(): string
    {
        return 'Ambil langkah sebuah skill, yaitu cara kerja yang sudah diajarkan pengguna, lalu ikuti langkahnya. '
            .'Panggil sebelum mengerjakan permintaan yang cocok dengan skill itu.';
    }

    public function schema(JsonSchema $schema): array
    {
        return ['nama' => $schema->string()->description('Nama skill, sama persis dengan yang ada di daftar')->required()];
    }

    public function handle(Request $request): string
    {
        $name = is_string($request['nama'] ?? null) ? $request['nama'] : '';
        $skill = $this->turn->find($name);

        if ($skill === null) {
            return "Skill \"{$name}\" tidak ada. Yang ada: {$this->turn->visible()->implode('name', ', ')}.";
        }

        $this->turn->use($skill);

        return $skill->instructions();
    }
}
