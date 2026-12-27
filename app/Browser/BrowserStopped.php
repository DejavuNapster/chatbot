<?php

namespace App\Browser;

use RuntimeException;

/**
 * Pengguna menekan Stop selagi browser bekerja.
 */
class BrowserStopped extends RuntimeException {}
