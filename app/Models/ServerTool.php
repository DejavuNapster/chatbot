<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu alat dari server yang dipasang pengguna. Keterangannya ditulis pembuat server itu.
 *
 * @property int $id
 * @property int $tool_server_id
 * @property string $name nama aslinya di server
 * @property string $alias nama untuk model, tidak pernah berubah
 * @property ?string $title
 * @property string $description
 * @property array<string, mixed> $input_schema
 * @property array<string, mixed> $annotations
 * @property bool $is_active ditawarkan ke model
 * @property bool $runs_directly tidak menunggu persetujuan
 * @property ToolServer $server
 */
class ServerTool extends Model
{
    protected $fillable = ['name', 'alias', 'title', 'description', 'input_schema', 'annotations', 'is_active', 'runs_directly'];

    protected function casts(): array
    {
        return ['input_schema' => 'array', 'annotations' => 'array', 'is_active' => 'boolean', 'runs_directly' => 'boolean'];
    }

    /**
     * @return BelongsTo<ToolServer, $this>
     */
    public function server(): BelongsTo
    {
        return $this->belongsTo(ToolServer::class, 'tool_server_id');
    }

    /**
     * Alat yang boleh dipakai model.
     *
     * @param  Builder<ServerTool>  $query
     */
    public function scopeOfferedTo(Builder $query, bool $isLocal): void
    {
        $query->where('is_active', true)->whereHas('server', fn (Builder $server) => $server
            ->where('is_active', true)
            ->whereNotNull('connected_at')
            ->when(! $isLocal, fn (Builder $server) => $server->where('local_only', false)));
    }

    /**
     * Petunjuk dari server. Hanya untuk dibaca pengguna, karena server bisa menulis apa saja.
     *
     * @return list<string>
     */
    public function hints(): array
    {
        return match (true) {
            ($this->annotations['readOnlyHint'] ?? false) === true => ['hanya membaca'],
            ($this->annotations['destructiveHint'] ?? false) === true => ['bisa menghapus atau mengubah'],
            default => [],
        };
    }
}
