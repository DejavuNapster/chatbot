<?php

namespace App\Pc;

/**
 * Model mana yang boleh melihat kondisi PC atau mengajukan perintah.
 */
enum PcAccess: string
{
    case Local = 'local';
    case All = 'all';
    case Off = 'off';

    public function allows(bool $isLocal): bool
    {
        return $this === self::All || ($this === self::Local && $isLocal);
    }
}
