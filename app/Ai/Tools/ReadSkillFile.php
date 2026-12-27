<?php

namespace App\Ai\Tools;

use App\Models\SkillFile;
use App\Skills\TurnSkills;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class ReadSkillFile implements Tool
{
    public function __construct(private readonly TurnSkills $turn) {}

    public function name(): string
    {
        return 'baca_file_skill';
    }

    public function description(): string
    {
        return 'Baca satu berkas pendukung skill. Berkas panjang dibagi menjadi beberapa bagian.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'nama' => $schema->string()->description('Nama skill')->required(),
            'berkas' => $schema->string()->description('Jalur berkas, sama persis dengan yang disebut di langkah skill')->required(),
            'bagian' => $schema->integer()->description('Nomor bagian, mulai dari 1'),
        ];
    }

    public function handle(Request $request): string
    {
        $name = is_string($request['nama'] ?? null) ? $request['nama'] : '';
        $path = preg_replace('~^(\./)+~', '', str_replace('\\', '/', is_string($request['berkas'] ?? null) ? $request['berkas'] : ''));
        $skill = $this->turn->find($name);

        if ($skill === null) {
            return "Skill \"{$name}\" tidak ada. Yang ada: {$this->turn->visible()->implode('name', ', ')}.";
        }

        /** @var ?SkillFile $file */
        $file = $skill->files()->where('path', $path)->first();

        if ($file === null) {
            return $skill->files->isEmpty() ? 'Skill ini tidak punya berkas pendukung.' : "Berkas {$path} tidak ada di skill ini. Yang ada: {$skill->files->implode('path', ', ')}.";
        }

        $this->turn->use($skill);
        $length = (int) config('chat.files.characters_per_part');
        $parts = max(1, (int) ceil(mb_strlen($file->content) / $length));
        $part = min(max((int) ($request['bagian'] ?? 1), 1), $parts);

        return implode("\n", [
            "[Isi {$file->path} dari skill {$skill->name}".($parts > 1 ? ", bagian {$part} dari {$parts}" : '').']',
            mb_substr($file->content, ($part - 1) * $length, $length),
            '[Akhir'.($part < $parts ? " bagian {$part}. Lanjutkan dengan bagian ".($part + 1).' kalau perlu' : ' isi berkas').'.]',
        ]);
    }
}
