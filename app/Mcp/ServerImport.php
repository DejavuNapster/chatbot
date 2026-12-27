<?php

namespace App\Mcp;

use Illuminate\Support\Arr;

/**
 * Membaca daftar server dari JSON yang dipakai Claude, VS Code, Cursor, dan aplikasi lain.
 */
class ServerImport
{
    /**
     * @return array<string, array<string, mixed>|string>|null isian formulir atau alasan penolakannya, menurut nama servernya. Kosong kalau bukan JSON
     */
    public static function parse(string $json): ?array
    {
        $data = json_decode(preg_replace('/^\x{FEFF}/u', '', $json) ?? $json, true);

        if (! is_array($data)) {
            return null;
        }

        $servers = $data['mcpServers'] ?? $data['servers'] ?? $data;
        $servers = array_filter(is_array($servers) ? $servers : [], is_array(...));

        return Arr::mapWithKeys($servers, fn (array $server, int|string $name): array => [(string) $name => self::details((string) $name, $server)]);
    }

    /**
     * @param  array<string, mixed>  $server
     * @return array<string, mixed>|string
     */
    private static function details(string $name, array $server): array|string
    {
        if (($server['type'] ?? null) === 'sse') {
            return 'Server jenis SSE lama belum didukung.';
        }

        // Sebagian aplikasi memakai nama lain untuk alamatnya.
        $url = $server['url'] ?? $server['httpUrl'] ?? $server['serverUrl'] ?? null;
        $common = ['name' => $name, 'is_active' => ($server['disabled'] ?? false) !== true];

        return is_string($url) && ! isset($server['command'])
            ? [...$common, 'transport' => ToolTransport::Web->value, 'url' => $url, 'headers' => self::rows($server['headers'] ?? [])]
            : [
                ...$common,
                'transport' => ToolTransport::Program->value,
                'command' => $server['command'] ?? '',
                'args' => array_map(self::text(...), array_values(Arr::wrap($server['args'] ?? []))),
                'folder' => $server['cwd'] ?? null,
                'env' => self::rows($server['env'] ?? []),
            ];
    }

    /**
     * @return list<array{name: string, value: string}>
     */
    private static function rows(mixed $values): array
    {
        $values = is_array($values) ? $values : [];

        return array_map(fn (int|string $name, mixed $value): array => ['name' => (string) $name, 'value' => self::text($value)], array_keys($values), array_values($values));
    }

    private static function text(mixed $value): string
    {
        return match (true) {
            is_bool($value) => $value ? 'true' : 'false',
            is_scalar($value) => (string) $value,
            $value === null => '',
            default => (string) json_encode($value),
        };
    }
}
