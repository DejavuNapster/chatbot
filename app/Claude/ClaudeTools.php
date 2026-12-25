<?php

namespace App\Claude;

use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Ai\Contracts\Approvable;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\ObjectSchema;
use Laravel\Ai\Tools\Request;

/**
 * Alat aplikasi ini, dalam bentuk server MCP yang dikenal Claude Code.
 */
class ClaudeTools
{
    /**
     * @param  list<Tool>  $tools
     */
    public function __construct(private readonly array $tools) {}

    public function isEmpty(): bool
    {
        return $this->tools === [];
    }

    /**
     * Benar kalau Claude Code hanya punya alat dari aplikasi ini, dan semuanya tersambung.
     *
     * @param  list<string>  $reported
     */
    public function match(array $reported): bool
    {
        $offered = array_map(fn (Tool $tool): string => ClaudeProgram::TOOL_PREFIX.$tool->name(), $this->tools);
        sort($offered);
        sort($reported);

        return $offered === $reported;
    }

    /**
     * Balasan untuk permintaan selain pemanggilan alat.
     *
     * @param  array<string, mixed>  $message
     * @return array<string, mixed>|object
     */
    public function answer(array $message): array|object
    {
        return match ($message['method'] ?? null) {
            'initialize' => [
                'protocolVersion' => $message['params']['protocolVersion'] ?? '2025-06-18',
                'capabilities' => ['tools' => (object) []],
                'serverInfo' => ['name' => ClaudeProgram::TOOL_SERVER, 'version' => '1.0.0'],
            ],
            'tools/list' => ['tools' => array_map($this->definition(...), $this->tools)],
            default => (object) [],
        };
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
