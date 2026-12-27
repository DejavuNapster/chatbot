<?php

namespace App\Mcp;

use RuntimeException;

/**
 * Server alat tidak bisa dipakai. Pesannya untuk pengguna. Isinya bisa memuat keterangan dari program itu, jadi tidak diteruskan ke model.
 */
class ServerFailed extends RuntimeException {}
