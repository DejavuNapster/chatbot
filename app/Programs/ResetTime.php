<?php

namespace App\Programs;

use Illuminate\Support\Carbon;

/**
 * Kalimat tentang kapan kuota langganan pulih.
 */
class ResetTime
{
    /**
     * @param  ?int  $resetsAt  dalam detik Unix
     */
    public static function describe(?int $resetsAt): string
    {
        if ($resetsAt === null) {
            return '';
        }

        $time = Carbon::createFromTimestamp($resetsAt, config('app.timezone'))->locale('id');

        return ' Pulih '.($time->isToday() ? 'hari ini' : $time->isoFormat('dddd, D MMMM')).' pukul '.$time->format('H.i').'.';
    }
}
