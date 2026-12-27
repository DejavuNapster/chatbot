<?php

namespace App\Desktop;

use RuntimeException;

/**
 * Pengguna menekan Stop selagi model memakai aplikasi.
 */
class DesktopStopped extends RuntimeException {}
