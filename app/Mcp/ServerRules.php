<?php

namespace App\Mcp;

use App\Models\Provider;
use App\Models\ToolServer;
use Closure;
use Illuminate\Validation\Rule;

/**
 * Aturan isian server alat, untuk formulir dan impor.
 */
class ServerRules
{
    /**
     * @param  ?ToolServer  $changing  server yang isinya akan diganti
     * @return array<string, list<mixed>>
     */
    public static function for(?ToolServer $changing): array
    {
        return [
            'name' => ['bail', 'required', 'string', 'max:40', self::isAvailable($changing)],
            'transport' => ['required', Rule::enum(ToolTransport::class)],
            'command' => ['exclude_unless:transport,program', 'bail', 'required', 'string', 'max:1000', 'not_regex:/[\r\n]/'],
            'args' => ['exclude_unless:transport,program', 'array', 'max:100'],
            'args.*' => ['present', 'nullable', 'string', 'max:8000'],
            'folder' => ['exclude_unless:transport,program', 'bail', 'nullable', 'string', 'max:1000', self::isFolder(...)],
            'env' => ['exclude_unless:transport,program', 'array', 'max:50'],
            'env.*.name' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z_][A-Za-z0-9_]*$/D'],
            'env.*.value' => ['nullable', 'string', 'max:8000'],
            'url' => ['exclude_unless:transport,web', 'bail', 'required', 'string', 'max:2000', 'url:http,https', self::isPrivate(...)],
            'headers' => ['exclude_unless:transport,web', 'array', 'max:50'],
            'headers.*.name' => ['required', 'string', 'max:200', 'regex:/^[A-Za-z0-9-]+$/D'],
            // Baris baru di dalam nilainya akan menambah header lain.
            'headers.*.value' => ['nullable', 'string', 'max:8000', 'not_regex:/[\r\n]/'],
            'is_active' => ['sometimes', 'boolean'],
            'local_only' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function messages(): array
    {
        return [
            'name.required' => 'Isi nama servernya.',
            'name.max' => 'Nama server maksimal :max huruf.',
            'command.*' => 'Isi programnya, misalnya npx.',
            'env.*.name.*' => 'Nama variabel hanya boleh berisi huruf, angka, dan garis bawah.',
            'url.required' => 'Isi alamat servernya.',
            'url.url' => 'Alamatnya tidak bisa dibaca. Contoh: https://contoh.com/mcp.',
            'headers.*.name.*' => 'Nama header hanya boleh berisi huruf, angka, dan tanda hubung.',
            'headers.*.value.not_regex' => 'Isi header tidak boleh berisi baris baru.',
        ];
    }

    /**
     * Isian untuk disimpan. Nilai yang dikosongkan memakai nilai yang sudah tersimpan, karena browser tidak pernah menerimanya.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function details(array $input, ?ToolServer $changing = null): array
    {
        $isWeb = $input['transport'] === ToolTransport::Web->value;
        $values = fn (string $field): array => collect($input[$field] ?? [])
            ->mapWithKeys(fn (array $row): array => [$row['name'] => ($row['value'] ?? '') === '' ? $changing?->{$field}[$row['name']] ?? '' : $row['value']])->all();

        return [
            ...array_intersect_key($input, ['name' => true, 'is_active' => true, 'local_only' => true]),
            'transport' => $input['transport'],
            'command' => $isWeb ? null : trim($input['command']),
            'args' => $isWeb ? null : array_map(strval(...), array_values($input['args'] ?? [])),
            'folder' => $isWeb ? null : ($input['folder'] ?? null),
            'env' => $isWeb ? null : $values('env'),
            'url' => $isWeb ? $input['url'] : null,
            'headers' => $isWeb ? $values('headers') : null,
        ];
    }

    private static function isAvailable(?ToolServer $changing): Closure
    {
        return function (string $attribute, string $name, Closure $fail) use ($changing): void {
            $isTaken = ToolServer::query()->whereKeyNot($changing?->id)->pluck('name')
                ->contains(fn (string $other): bool => mb_strtolower($other) === mb_strtolower($name));

            if ($isTaken) {
                $fail('Sudah ada server dengan nama ini.');
            }
        };
    }

    private static function isFolder(string $attribute, string $folder, Closure $fail): void
    {
        if (! ToolServer::hasPlaceholder($folder) && ! is_dir($folder)) {
            $fail('Folder ini tidak ditemukan.');
        }
    }

    /** Key di header tidak boleh lewat jaringan tanpa enkripsi. */
    private static function isPrivate(string $attribute, string $url, Closure $fail): void
    {
        if (! str_starts_with(strtolower($url), 'https://') && ! Provider::runsOnThisComputer($url)) {
            $fail('Alamat harus diawali https://, kecuali server di PC ini.');
        }
    }
}
