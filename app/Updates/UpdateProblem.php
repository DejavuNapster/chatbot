<?php

namespace App\Updates;

use RuntimeException;

/**
 * Pembaruan gagal diperiksa, diunduh, atau dipasang. Pesannya ditampilkan ke pengguna.
 */
class UpdateProblem extends RuntimeException {}
