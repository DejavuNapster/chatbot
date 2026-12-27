<?php

namespace App\Skills;

use App\Models\Skill;
use Closure;
use Illuminate\Support\Str;

/**
 * Aturan isi skill, untuk formulir pengguna dan draf dari model.
 */
class SkillRules
{
    private const MAX_LINES = 500;

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function tidy(array $input): array
    {
        foreach (['name', 'when_to_use'] as $field) {
            if (is_string($input[$field] ?? null)) {
                $input[$field] = Str::squish($input[$field]);
            }
        }

        if (is_string($input['steps'] ?? null)) {
            $steps = preg_replace('/[ \t]+$/m', '', str_replace(["\r\n", "\r"], "\n", $input['steps']));
            $input['steps'] = trim(preg_replace('/\n{3,}/', "\n\n", $steps));
        }

        return $input;
    }

    /**
     * @param  ?Skill  $changing  skill yang isinya akan diganti
     * @return array<string, list<mixed>>
     */
    public static function for(?Skill $changing): array
    {
        $limits = config('chat.skills');

        return [
            'name' => ['bail', 'required', 'string', "max:{$limits['max_name_length']}", 'regex:/^[\p{L}\p{N}]/u', self::isAvailable($changing)],
            'when_to_use' => ['bail', 'required', 'string', "max:{$limits['max_when_length']}"],
            'steps' => ['bail', 'required', 'string', "max:{$limits['max_steps_length']}", self::isShort(...)],
        ];
    }

    /**
     * Berkas pendukung dari skill yang diimpor.
     *
     * @return array<string, list<mixed>>
     */
    public static function files(): array
    {
        $limits = config('chat.skills');

        return [
            'files' => ['sometimes', 'array', "max:{$limits['max_files']}"],
            'files.*.path' => ['required', 'string', 'max:250', 'distinct'],
            'files.*.content' => ['present', 'nullable', 'string', "max:{$limits['max_file_length']}"],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'name.required' => 'Isi nama skill-nya.',
            'name.max' => 'Nama skill maksimal :max huruf.',
            'name.regex' => 'Nama skill harus diawali huruf atau angka.',
            'when_to_use.required' => 'Jelaskan kapan skill ini dipakai.',
            'when_to_use.max' => 'Kapan dipakai maksimal :max huruf.',
            'steps.required' => 'Isi langkahnya.',
            'steps.max' => 'Langkah maksimal :max huruf.',
            'files.max' => 'Berkas pendukung maksimal :max.',
            'files.*.content.max' => 'Setiap berkas pendukung maksimal :max huruf.',
        ];
    }

    private static function isAvailable(?Skill $changing): Closure
    {
        return function (string $attribute, string $name, Closure $fail) use ($changing): void {
            $store = app(SkillStore::class);
            $same = $store->named($name);

            if ($same !== null && ! $same->is($changing)) {
                $fail('Sudah ada skill dengan nama ini.');
            } elseif ($changing === null && $store->isFull()) {
                $fail('Sudah ada '.config('chat.skills.max_count').' skill. Hapus yang tidak dipakai dulu.');
            }
        };
    }

    private static function isShort(string $attribute, string $steps, Closure $fail): void
    {
        if (substr_count($steps, "\n") >= self::MAX_LINES) {
            $fail('Langkah maksimal '.self::MAX_LINES.' baris.');
        }
    }
}
