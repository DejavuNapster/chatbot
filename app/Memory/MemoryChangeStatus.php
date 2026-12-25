<?php

namespace App\Memory;

enum MemoryChangeStatus: string
{
    /** Menunggu keputusan pengguna. */
    case Proposed = 'proposed';
    case Applied = 'applied';

    /** Dibatalkan setelah tersimpan, atau usulannya ditolak. */
    case Cancelled = 'cancelled';

    /** Tidak disimpan karena batas ingatan tercapai. */
    case Full = 'full';
}
