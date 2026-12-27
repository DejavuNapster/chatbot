<?php

namespace App\Ai\Tools;

use App\Mcp\InvalidToolUse;
use App\Mcp\ToolUseReport;
use App\Mcp\ToolUseRunner;
use App\Mcp\ToolUseStore;
use App\Mcp\TurnTools;
use App\Models\ServerTool;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\McpTool;
use Laravel\Ai\Tools\Request;
use Laravel\Mcp\Client\Primitives\Tool as ToolDetails;
use Laravel\Mcp\Exceptions\MirroredParameterException;

/**
 * Alat dari server yang dipasang pengguna.
 */
class UseServerTool extends ProposalTool
{
    public function __construct(
        private readonly ServerTool $tool,
        private readonly TurnTools $turn,
        private readonly ToolUseStore $uses,
        private readonly ToolUseRunner $runner,
    ) {}

    public function name(): string
    {
        return $this->tool->alias;
    }

    public function description(): string
    {
        return $this->tool->description;
    }

    public function schema(JsonSchema $schema): array
    {
        try {
            // SDK sudah bisa menyederhanakan skema dari server menjadi bentuk yang diterima semua penyedia.
            return (new McpTool(new ToolDetails(null, $this->tool->name, null, null, $this->tool->input_schema, null, [], null)))->schema($schema);
        } catch (MirroredParameterException) {
            return [];
        }
    }

    protected function propose(ToolCall $call, Request $request): void
    {
        if ($this->turn->wasRefused($this->tool, $call->arguments)) {
            throw new InvalidToolUse('Belum diajukan, karena pengguna baru saja menolak alat ini dengan isian yang sama. Jangan mengajukannya lagi. Kalau tidak ada langkah lain, selesaikan jawabanmu sekarang.');
        }

        $isDirect = $this->turn->runsDirectly($this->tool);
        $use = $this->uses->propose($this->turn, $call, $this->tool, $isDirect);
        $this->turn->add($use, $this->tool);

        if ($isDirect) {
            $this->runner->execute($use, $this->turn->connection($this->tool->server));
        }
    }

    protected function isProposed(string $callId): bool
    {
        return $this->turn->has($callId);
    }

    protected function awaitsUser(string $callId): bool
    {
        return $this->turn->find($callId)?->is_direct !== true;
    }

    protected function report(string $callId): ?string
    {
        $use = $this->turn->take($callId);

        return $use === null ? null : ToolUseReport::for($use, (int) config('chat.tools.output_for_model'));
    }
}
