<?php

namespace App\Updates;

use App\Files\PlanLock;

/**
 * Hanya satu pembaruan yang diunduh pada satu waktu.
 */
class UpdateLock extends PlanLock
{
    protected const NAME = 'update';
}
