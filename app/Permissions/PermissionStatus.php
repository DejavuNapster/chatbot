<?php

namespace App\Permissions;

enum PermissionStatus: string
{
    /** Menunggu keputusan pengguna. */
    case Pending = 'pending';
    case Granted = 'granted';

    /** Pengguna menekan Jangan. */
    case Declined = 'declined';

    /** Gugur karena pesan baru, Stop, atau jawaban yang gagal. */
    case Cancelled = 'cancelled';
}
