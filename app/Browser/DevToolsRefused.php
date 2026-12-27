<?php

namespace App\Browser;

use RuntimeException;

/**
 * Browser menolak satu perintah, misalnya karena halamannya sudah berganti.
 */
class DevToolsRefused extends RuntimeException {}
