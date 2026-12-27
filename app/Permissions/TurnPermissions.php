<?php

namespace App\Permissions;

use App\Chat\PendingTurn;
use App\Files\TurnFiles;
use App\Models\Folder;
use App\Models\PermissionRequest;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Izin yang masih bisa diminta model selama satu giliran, dan yang sudah dimintanya.
 */
class TurnPermissions
{
    /** @var array<string, PermissionRequest> permintaan di jawaban ini, menurut panggilan alatnya */
    private array $requests = [];

    /** @var list<PermissionRequest> yang ditolak pengguna di jawaban ini */
    private array $refused = [];

    private function __construct(private readonly TurnFiles $files) {}

    public static function for(PendingTurn $turn, TurnFiles $files): self
    {
        $permissions = new self($files);

        foreach ($turn->resumes === null ? [] : PermissionRequest::query()->where('message_id', $turn->resumes->id)->with('folder')->orderBy('id')->get() as $request) {
            $permissions->add($request);

            if ($request->status === PermissionStatus::Declined) {
                $permissions->refused[] = $request;
            }
        }

        return $permissions;
    }

    /**
     * Yang sudah dimiliki tidak ditawarkan, supaya model tidak meminta izin yang tidak perlu.
     *
     * @return list<PermissionKind>
     */
    public function available(): array
    {
        return array_values(array_filter(PermissionKind::cases(), fn (PermissionKind $kind): bool => match ($kind) {
            PermissionKind::Commands => ! Setting::commandAccess()->allows($this->files->isLocal),
            PermissionKind::PcStatus => ! $this->files->canSeePc(),
            PermissionKind::NewFolder => true,
            PermissionKind::WriteFolder => $this->readOnlyFolders()->isNotEmpty(),
        }));
    }

    /**
     * @return Collection<int, Folder>
     */
    public function readOnlyFolders(): Collection
    {
        return $this->files->folders()->reject(fn (Folder $folder): bool => $folder->can_write)->values();
    }

    public function has(string $toolCallId): bool
    {
        return isset($this->requests[$toolCallId]);
    }

    /** Ambil permintaan yang akan dilaporkan. Sebagian server model memakai ulang nomor panggilannya, jadi hanya berlaku sekali. */
    public function take(string $toolCallId): ?PermissionRequest
    {
        $request = $this->requests[$toolCallId] ?? null;
        unset($this->requests[$toolCallId]);

        return $request;
    }

    public function add(PermissionRequest $request): void
    {
        $this->requests[$request->tool_call_id] = $request;
    }

    /** Masih ada permintaan yang sama dan belum diputuskan di jawaban ini. */
    public function isWaitingFor(PermissionKind $kind, ?Folder $folder): bool
    {
        return array_any($this->requests, fn (PermissionRequest $request): bool => $request->status === PermissionStatus::Pending && self::isSame($request, $kind, $folder));
    }

    public function wasRefused(PermissionKind $kind, ?Folder $folder): bool
    {
        return array_any($this->refused, fn (PermissionRequest $request): bool => self::isSame($request, $kind, $folder));
    }

    private static function isSame(PermissionRequest $request, PermissionKind $kind, ?Folder $folder): bool
    {
        return $request->kind === $kind && ($folder === null || $request->folder_id === $folder->id);
    }
}
