<?php

namespace App\Files;

enum PlanStatus: string
{
    /** Menunggu keputusan pengguna. */
    case Pending = 'pending';
    case Running = 'running';
    case Applied = 'applied';

    /** Pengguna menekan Jangan. */
    case Declined = 'declined';

    /** Gugur karena pesan baru, Stop, atau jawaban yang gagal. */
    case Cancelled = 'cancelled';
    case Undone = 'undone';
}
