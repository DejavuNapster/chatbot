<?php

namespace App\Http\Controllers;

use App\Http\Requests\FolderRequest;
use App\Models\PermissionRequest;
use App\Permissions\PermissionKind;
use App\Permissions\PermissionStore;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Keputusan pengguna atas izin yang diminta model di obrolan.
 */
class PermissionRequestController extends Controller
{
    public function __construct(private readonly PermissionStore $permissions) {}

    public function grant(PermissionRequest $permission): Response
    {
        $problem = match (true) {
            $permission->kind === PermissionKind::NewFolder => 'Pilih foldernya terlebih dahulu.',
            $permission->kind === PermissionKind::WriteFolder && $permission->folder === null => 'Folder ini sudah tidak terdaftar.',
            default => null,
        };

        if ($problem !== null) {
            throw ValidationException::withMessages(['permission' => $problem]);
        }

        $this->open($permission);

        return response()->noContent();
    }

    /** Izinkan folder yang dipilih pengguna lewat formulirnya. */
    public function folder(FolderRequest $request, PermissionRequest $permission): RedirectResponse
    {
        abort_unless($permission->kind === PermissionKind::NewFolder, 404);

        $this->open($permission, $request->validated());

        return back();
    }

    public function decline(PermissionRequest $permission): Response
    {
        $this->permissions->decline($permission);

        return response()->noContent();
    }

    /**
     * @param  ?array{name: string, path: string, can_write: bool, local_only: bool}  $newFolder
     */
    private function open(PermissionRequest $permission, ?array $newFolder = null): void
    {
        if (! $this->permissions->grant($permission, $newFolder)) {
            throw ValidationException::withMessages(['permission' => 'Permintaan ini sudah tidak menunggu keputusan.']);
        }
    }
}
