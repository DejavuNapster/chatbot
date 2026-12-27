<?php

namespace App\Mcp;

use App\Chat\PendingTurn;
use App\Chat\TurnRegistry;
use App\Files\TurnFiles;
use App\Models\ServerTool;
use App\Models\ToolServer;
use App\Models\ToolUse;
use App\Pc\CommandStatus;
use Illuminate\Support\Collection;

/**
 * Keadaan alat dari server selama satu giliran: apa yang ditawarkan ke model ini, dan apa saja yang sudah diajukannya.
 */
class TurnTools
{
    /** @var array<string, ToolUse> pemakaian di jawaban ini, menurut panggilannya */
    private array $uses = [];

    /** @var list<string> pemakaian yang ditolak pengguna di jawaban ini */
    private array $refused = [];

    /** @var array<int, ServerConnection> */
    private array $connections = [];

    /**
     * @param  Collection<int, ServerTool>  $offered
     */
    private function __construct(public readonly TurnFiles $files, private readonly Collection $offered) {}

    public static function for(PendingTurn $turn, TurnFiles $files): self
    {
        $offered = ServerTool::query()->offeredTo($files->isLocal)->with('server')->orderBy('id')->get()->toBase();
        $uses = $turn->resumes === null ? collect() : ToolUse::query()->where('message_id', $turn->resumes->id)->with('tool.server')->orderBy('id')->get();

        // Saat melanjutkan jawaban, SDK membutuhkan alat yang tadi dijeda walaupun sudah dimatikan atau dihapus.
        $missing = $uses->pluck('alias')->unique()->diff($offered->pluck('alias'))->map(fn (string $alias): ServerTool => self::removed($uses->firstWhere('alias', $alias)));
        $tools = new self($files, $offered->concat($missing));

        foreach ($uses as $use) {
            $tools->uses[$use->tool_call_id] = $use;

            if ($use->status === CommandStatus::Declined) {
                $tools->refused[] = self::comparable($use->alias, $use->arguments);
            }
        }

        return $tools;
    }

    /**
     * @return Collection<int, ServerTool>
     */
    public function offered(): Collection
    {
        return $this->offered;
    }

    /** Keterangan untuk pengguna selama alat ini disiapkan. Kosong kalau bukan alat dari server. */
    public function activity(string $alias): ?string
    {
        $tool = $this->offered->firstWhere('alias', $alias);

        return $tool === null ? null : 'Memakai '.($tool->title ?? $tool->name)." dari {$tool->server->name}…";
    }

    /**
     * Data khusus model lokal tidak boleh keluar lewat alat tanpa ditanya, kecuali servernya memang untuk data seperti itu.
     * Sesudah membaca halaman web atau isi aplikasi, semuanya ditanyakan dulu.
     */
    public function runsDirectly(ServerTool $tool): bool
    {
        return $tool->runs_directly && ! $this->files->hasReadOutside() && ($tool->server->local_only || ! $this->files->isSecret());
    }

    public function has(string $toolCallId): bool
    {
        return isset($this->uses[$toolCallId]);
    }

    public function find(string $toolCallId): ?ToolUse
    {
        return $this->uses[$toolCallId] ?? null;
    }

    /** Ambil pemakaian yang akan dilaporkan. Sebagian server model memakai ulang nomor panggilannya, jadi hanya berlaku sekali. */
    public function take(string $toolCallId): ?ToolUse
    {
        $use = $this->find($toolCallId);
        unset($this->uses[$toolCallId]);

        return $use;
    }

    public function add(ToolUse $use, ServerTool $tool): void
    {
        $this->uses[$use->tool_call_id] = $use;
        $this->files->touchTool($tool->server->local_only);
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function wasRefused(ServerTool $tool, array $arguments): bool
    {
        return in_array(self::comparable($tool->alias, $arguments), $this->refused, true);
    }

    /** Sambungan untuk alat yang langsung jalan. Dipakai bersama sampai jawabannya selesai. */
    public function connection(ToolServer $server): ServerConnection
    {
        return $this->connections[$server->id] ??= new ServerConnection($server, fn (): bool => app(TurnRegistry::class)->active($this->files->conversationId) === null);
    }

    public function close(): void
    {
        foreach ($this->connections as $connection) {
            $connection->close();
        }

        $this->connections = [];
    }

    private static function removed(ToolUse $use): ServerTool
    {
        return $use->tool ?? (new ServerTool(['name' => $use->tool_name, 'alias' => $use->alias, 'description' => 'Sudah tidak ada.', 'input_schema' => [], 'annotations' => []]))
            ->setRelation('server', new ToolServer(['name' => $use->server_name, 'local_only' => false]));
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private static function comparable(string $alias, array $arguments): string
    {
        ksort($arguments);

        return $alias.json_encode($arguments);
    }
}
