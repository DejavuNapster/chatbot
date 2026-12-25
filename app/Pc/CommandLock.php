<?php

namespace App\Pc;

use App\Files\PlanLock;

/**
 * Hanya satu perintah yang berjalan pada satu waktu.
 */
class CommandLock extends PlanLock
{
    protected const NAME = 'commands';
}
