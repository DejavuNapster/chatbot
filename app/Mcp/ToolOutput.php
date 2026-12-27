<?php

namespace App\Mcp;

use Laravel\Mcp\Client\Schema\ToolResult;

/**
 * Jawaban sebuah alat, dalam bentuk teks.
 */
final readonly class ToolOutput
{
    private function __construct(public string $text, public bool $isError) {}

    public static function from(ToolResult $result): self
    {
        $parts = array_filter(array_map(self::describe(...), $result->content), fn (string $part): bool => $part !== '');

        if ($parts === [] && $result->structuredContent !== null) {
            $parts = [json_encode($result->structuredContent, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)];
        }

        return new self(mb_scrub(implode("\n", $parts)), $result->isError);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private static function describe(array $item): string
    {
        $text = fn (mixed $value): string => is_scalar($value) ? (string) $value : '';
        $resource = is_array($item['resource'] ?? null) ? $item['resource'] : [];

        return match ($item['type'] ?? null) {
            'text' => $text($item['text'] ?? ''),
            'image' => "(gambar {$text($item['mimeType'] ?? '')}, tidak ditampilkan)",
            'audio' => "(suara {$text($item['mimeType'] ?? '')}, tidak ditampilkan)",
            'resource_link' => trim("{$text($item['name'] ?? '')} {$text($item['uri'] ?? '')}"),
            'resource' => isset($resource['text']) ? $text($resource['text']) : "(berkas {$text($resource['uri'] ?? '')}, tidak ditampilkan)",
            default => '',
        };
    }
}
