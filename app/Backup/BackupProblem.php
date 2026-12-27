<?php

namespace App\Backup;

use RuntimeException;

/**
 * Cadangan gagal dibuat, dibuka, atau dipulihkan. Pesannya ditampilkan ke pengguna.
 */
class BackupProblem extends RuntimeException
{
    public static function damaged(): self
    {
        return new self('File cadangannya rusak atau tidak lengkap. Coba salinan yang lain.');
    }

    public static function newer(): self
    {
        return new self('Cadangan ini dibuat oleh versi Chatbot yang lebih baru. Pasang versi terbaru, lalu coba lagi.');
    }

    public static function notSaved(): self
    {
        return new self('File gagal ditulis. Pastikan ruang disk masih cukup, lalu coba lagi.');
    }
}
