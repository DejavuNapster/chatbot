<?php

namespace App\Pc;

use RuntimeException;

/**
 * Pesannya boleh ditampilkan kepada pengguna. Penyebab aslinya ada di getPrevious().
 */
class PowerShellFailed extends RuntimeException {}
