<?php

namespace App\Files;

/**
 * Hanya satu rencana yang dikerjakan pada satu waktu. Windows melepas kunci file saat prosesnya mati,
 * jadi rencana yang terhenti di tengah jalan bisa dibedakan dari yang masih berjalan.
 */
class PlanLock
{
    protected const NAME = 'file-plans';

    /**
     * @template T
     *
     * @param  callable(): T  $work
     * @param  bool  $waits  salah kalau pekerjaannya boleh dilewati saat ada yang sedang berjalan
     * @return T|null
     */
    public function during(callable $work, bool $waits = true): mixed
    {
        $file = fopen(storage_path('framework/cache/'.static::NAME.'.lock'), 'c');

        try {
            return flock($file, $waits ? LOCK_EX : LOCK_EX | LOCK_NB) ? $work() : null;
        } finally {
            // Program yang dibuka oleh perintah bisa ikut memegang file ini, jadi menutupnya saja belum tentu melepas kuncinya.
            flock($file, LOCK_UN);
            fclose($file);
        }
    }
}
