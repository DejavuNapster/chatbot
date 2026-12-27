<?php

namespace App\Ai\Tools;

use App\Chat\TurnContext;
use App\Models\Folder;
use App\Permissions\InvalidPermission;
use App\Permissions\PermissionKind;
use App\Permissions\PermissionStore;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request;

class RequestPermission extends ProposalTool
{
    private const REASON_LENGTH = 300;

    private const EXPLANATIONS = [
        'perintah' => 'menjalankan perintah PowerShell',
        'kondisi_pc' => 'melihat kondisi PC',
        'folder' => 'membuka folder yang belum terdaftar, dan pengguna yang memilih foldernya',
        'ubah_folder' => 'mengubah isi folder yang sekarang hanya bisa dibaca',
    ];

    public function __construct(private readonly TurnContext $turn, private readonly PermissionStore $store) {}

    public function name(): string
    {
        return 'minta_izin';
    }

    public function description(): string
    {
        return 'Minta izin yang belum kamu punya, kalau permintaan pengguna tidak bisa dikerjakan tanpanya. Pengguna memutuskannya dengan tombol di obrolan, lalu kamu bisa langsung melanjutkan.';
    }

    public function schema(JsonSchema $schema): array
    {
        $kinds = $this->kinds();
        $folders = $this->folderNames();

        return [
            'izin' => $schema->string()->enum($kinds)
                ->description(implode('; ', array_map(fn (string $kind): string => "{$kind}: ".self::EXPLANATIONS[$kind], $kinds)))->required(),
            'alasan' => $schema->string()->description('Untuk apa izin ini, satu kalimat dalam bahasa Indonesia untuk pengguna')->required(),
            ...$folders === '' ? [] : ['folder' => $schema->string()->description("Hanya untuk ubah_folder: {$folders}")],
        ];
    }

    protected function propose(ToolCall $call, Request $request): void
    {
        $permissions = $this->turn->permissions;
        $kind = PermissionKind::tryFrom(Str::lower($this->text($request, 'izin')))
            ?? throw new InvalidPermission('Belum diajukan. Pilih salah satu: '.implode(', ', $this->kinds()).'.');
        $folder = $kind === PermissionKind::WriteFolder ? $this->folder($this->text($request, 'folder')) : null;
        $reason = Str::limit(Str::squish($this->text($request, 'alasan')), self::REASON_LENGTH, '…');

        throw_unless(in_array($kind, $permissions->available(), true), InvalidPermission::class, 'Tidak perlu diajukan. Izin itu sudah ada, jadi langsung pakai alatnya.');
        throw_if($reason === '', InvalidPermission::class, 'Belum diajukan. Tulis alasannya untuk pengguna.');
        throw_if($permissions->wasRefused($kind, $folder), InvalidPermission::class, 'Belum diajukan, karena pengguna baru saja menolak izin ini. Jangan memintanya lagi. Selesaikan jawabanmu tanpa izin itu.');
        throw_if($permissions->isWaitingFor($kind, $folder), InvalidPermission::class, 'Izin ini sudah kamu ajukan dan sedang menunggu pengguna.');

        $permissions->add($this->store->propose($this->turn, $call, $kind, $reason, $folder));
    }

    protected function isProposed(string $callId): bool
    {
        return $this->turn->permissions->has($callId);
    }

    protected function report(string $callId): ?string
    {
        return $this->turn->permissions->take($callId)?->report();
    }

    /**
     * @throws InvalidPermission
     */
    private function folder(string $name): Folder
    {
        return $this->turn->permissions->readOnlyFolders()->first(fn (Folder $folder): bool => mb_strtolower($folder->name) === mb_strtolower($name))
            ?? throw new InvalidPermission('Belum diajukan. Folder yang bisa diminta: '.($this->folderNames() ?: 'tidak ada').'.');
    }

    /**
     * @return list<string>
     */
    private function kinds(): array
    {
        return array_column($this->turn->permissions->available(), 'value');
    }

    private function folderNames(): string
    {
        return $this->turn->permissions->readOnlyFolders()->pluck('name')->implode(', ');
    }

    private function text(Request $request, string $name): string
    {
        return is_string($request[$name] ?? null) ? trim($request[$name]) : '';
    }
}
