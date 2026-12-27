<?php

namespace App\Permissions;

/**
 * Izin yang bisa diminta model. Nilainya dipakai di alat minta_izin.
 */
enum PermissionKind: string
{
    /** Mengajukan perintah PowerShell. */
    case Commands = 'perintah';

    /** Melihat kondisi PC. */
    case PcStatus = 'kondisi_pc';

    /** Membaca folder yang belum terdaftar. Pengguna yang memilih foldernya. */
    case NewFolder = 'folder';

    /** Mengubah isi folder yang selama ini hanya dibaca. */
    case WriteFolder = 'ubah_folder';
}
