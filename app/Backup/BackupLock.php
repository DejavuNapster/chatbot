<?php

namespace App\Backup;

use App\Files\PlanLock;

/**
 * Hanya satu cadangan yang dibuat atau dipulihkan pada satu waktu.
 */
class BackupLock extends PlanLock
{
    protected const NAME = 'backup';
}
