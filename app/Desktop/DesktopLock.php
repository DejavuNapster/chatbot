<?php

namespace App\Desktop;

use App\Files\PlanLock;

/**
 * Keyboard dan jendela paling depan hanya ada satu, jadi aplikasi dipakai oleh satu permintaan pada satu waktu.
 */
class DesktopLock extends PlanLock
{
    protected const NAME = 'desktop';
}
