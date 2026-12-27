<?php

namespace App\Models;

use App\Mcp\ToolTransport;
use Database\Factories\ToolServerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Server alat (MCP) yang dipasang pengguna.
 *
 * @property int $id
 * @property string $name
 * @property ToolTransport $transport
 * @property ?string $command
 * @property ?list<string> $args
 * @property ?string $folder
 * @property ?array<string, string> $env
 * @property ?string $url
 * @property ?array<string, string> $headers
 * @property bool $is_active
 * @property bool $local_only
 * @property ?Carbon $connected_at kosong kalau belum pernah dijalankan dengan isi yang sekarang
 * @property ?string $problem kesalahan sambungan terakhir, untuk pengguna
 */
class ToolServer extends Model
{
    /** @use HasFactory<ToolServerFactory> */
    use HasFactory;

    /** Mengubah salah satunya berarti yang dijalankan bukan lagi yang disetujui pengguna. */
    public const CONNECTION = ['transport', 'command', 'args', 'folder', 'env', 'url', 'headers'];

    private const PLACEHOLDER = '/\$\{[^}]+\}/';

    protected $fillable = [...self::CONNECTION, 'name', 'is_active', 'local_only', 'connected_at', 'problem'];

    protected $hidden = ['env', 'headers'];

    protected function casts(): array
    {
        return [
            'transport' => ToolTransport::class,
            'args' => 'encrypted:array',
            'env' => 'encrypted:array',
            'url' => 'encrypted',
            'headers' => 'encrypted:array',
            'is_active' => 'boolean',
            'local_only' => 'boolean',
            'connected_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<ServerTool, $this>
     */
    public function tools(): HasMany
    {
        return $this->hasMany(ServerTool::class)->orderBy('id');
    }

    /**
     * Semua server untuk halaman yang mengelolanya.
     *
     * @return list<array<string, mixed>>
     */
    public static function summaries(): array
    {
        return self::query()->with('tools')->orderBy('id')->get()->map->summary()->all();
    }

    /**
     * Nilai yang tersimpan tidak pernah dikirim ke browser. Isian contoh dari impor bukan rahasia.
     *
     * @return array<string, mixed>
     */
    public function summary(): array
    {
        $rows = fn (?array $values): array => array_map(
            fn (string $name, string $value): array => ['name' => $name, 'value' => self::hasPlaceholder($value) ? $value : null],
            array_keys($values ?? []), array_values($values ?? []),
        );

        return [
            ...$this->only(['id', 'name', 'command', 'args', 'folder', 'url', 'is_active', 'local_only', 'problem']),
            'transport' => $this->transport->value,
            'command_line' => $this->commandLine(),
            'env' => $rows($this->env),
            'headers' => $rows($this->headers),
            'placeholders' => $this->placeholders(),
            'is_connected' => $this->connected_at !== null,
            'tools' => $this->tools->map(fn (ServerTool $tool): array => [
                ...$tool->only(['id', 'name', 'title', 'description', 'is_active', 'runs_directly']),
                'hints' => $tool->hints(),
            ])->all(),
        ];
    }

    /** Perintah lengkapnya, untuk dibaca pengguna. */
    public function commandLine(): string
    {
        $quote = fn (string $part): string => $part === '' || preg_match('/[\s"]/u', $part) === 1 ? '"'.str_replace('"', '\"', $part).'"' : $part;

        return implode(' ', array_map($quote, [(string) $this->command, ...$this->args ?? []]));
    }

    /**
     * Isian contoh dari JSON yang diimpor, misalnya ${GITHUB_TOKEN}, dan belum diganti pengguna.
     *
     * @return list<string>
     */
    public function placeholders(): array
    {
        $values = $this->transport === ToolTransport::Web
            ? [(string) $this->url, ...array_values($this->headers ?? [])]
            : [(string) $this->command, ...$this->args ?? [], (string) $this->folder, ...array_values($this->env ?? [])];

        preg_match_all(self::PLACEHOLDER, implode("\n", $values), $found);

        return array_values(array_unique($found[0]));
    }

    public static function hasPlaceholder(string $value): bool
    {
        return preg_match(self::PLACEHOLDER, $value) === 1;
    }
}
