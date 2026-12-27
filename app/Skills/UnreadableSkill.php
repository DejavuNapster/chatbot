<?php

namespace App\Skills;

use RuntimeException;

/**
 * Berkas impor tidak bisa dibaca sebagai skill. Pesannya untuk pengguna.
 */
class UnreadableSkill extends RuntimeException {}
