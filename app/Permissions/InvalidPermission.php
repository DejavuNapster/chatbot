<?php

namespace App\Permissions;

use RuntimeException;

/**
 * Permintaan izin dari model tidak bisa diajukan. Pesannya untuk model, supaya bisa memperbaikinya.
 */
class InvalidPermission extends RuntimeException {}
