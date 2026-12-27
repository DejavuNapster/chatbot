<?php

namespace App\Programs;

use Closure;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\ObjectSchema;
use Laravel\Ai\Tools\Request;

/**
 * Alat aplikasi ini, dalam bentuk yang dikenal server MCP.
 */
class ProgramTools
{
    /**
     * @param  list<Tool>  $tools
     * @param  ?Closure(): ?array{mime: string, data: string}  $picture  gambar yang menyertai hasil alat terakhir
     */
    public function __construct(private readonly array $tools, private readonly ?Closure $picture = null) {}

    public function isEmpty(): bool
    {
        return $this->tools === [];
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(fn (Tool $tool): string => $tool->name(), $this->tools);
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function definitions(): array
    {
        return array_map($this->definition(...), $this->tools);
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return ?string hasil untuk model, atau kosong kalau usulannya menunggu pengguna
     */
    public function call(string $name, array $arguments, string $callId): ?string
    {
        $tool = $this->find($name);
        $request = new Request($arguments, $callId);

        return match (true) {
            $tool === null => "Alat {$name} tidak ada.",
            $tool instanceof Approvable && $tool->shouldRequestApproval($request) !== null => null,
            default => (string) $tool->handle($request),
        };
    }

    /**
     * Laporan untuk usulan yang sudah diputuskan pengguna.
     *
     * @param  array<string, mixed>  $arguments
     */
    public function report(string $name, array $arguments, string $callId): string
    {
        return (string) $this->find($name)?->handle(new Request($arguments, $callId));
    }

    /**
     * @return ?array{mime: string, data: string}
     */
    public function picture(): ?array
    {
        return $this->picture === null ? null : ($this->picture)();
    }

    private function find(string $name): ?Tool
    {
        return array_find($this->tools, fn (Tool $tool): bool => $tool->name() === $name);
    }

    /**
     * @return array<string, mixed>
     */
    private function definition(Tool $tool): array
    {
        $schema = $tool->schema(new JsonSchemaTypeFactory);
        $details = $schema === [] ? [] : (new ObjectSchema($schema))->toSchema();

        return [
            'name' => $tool->name(),
            'description' => (string) $tool->description(),
            'inputSchema' => ['type' => 'object', 'properties' => (object) ($details['properties'] ?? []), 'required' => $details['required'] ?? []],
        ];
    }
}
