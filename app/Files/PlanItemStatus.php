<?php

namespace App\Files;

enum PlanItemStatus: string
{
    case Pending = 'pending';

    /** Tidak bisa dipilih, misalnya karena sudah ada file bernama sama di tujuan. */
    case Blocked = 'blocked';

    /** Centangnya dilepas pengguna, atau keadaannya berubah sejak pratinjau. */
    case Skipped = 'skipped';
    case Done = 'done';
    case Failed = 'failed';
    case Undone = 'undone';
}
