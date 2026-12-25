<?php

namespace App\Programs;

use App\Ai\TranslatedError;
use RuntimeException;

/**
 * Program resmi tidak bisa menyelesaikan permintaan. Pesan untuk pengguna sudah disiapkan, dan rincian teknisnya untuk log.
 */
abstract class ProgramFailed extends RuntimeException
{
    final protected function __construct(public readonly TranslatedError $error, string $detail)
    {
        parent::__construct($detail);
    }
}
