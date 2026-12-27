<?php

namespace App\Browser;

use App\Files\PlanLock;

/**
 * Browser hanya boleh dibuka atau ditutup oleh satu permintaan pada satu waktu.
 */
class BrowserLock extends PlanLock
{
    protected const NAME = 'browser';
}
