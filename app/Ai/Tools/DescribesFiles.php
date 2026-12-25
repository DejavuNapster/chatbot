<?php

namespace App\Ai\Tools;

use Illuminate\Support\Carbon;
use Illuminate\Support\Number;

trait DescribesFiles
{
    /**
     * @param  array{path: string, is_folder: bool, size: int, modified_at: int}  $entry
     */
    private function line(array $entry): string
    {
        return $entry['is_folder']
            ? "{$entry['path']}/"
            : "{$entry['path']} (".Number::fileSize($entry['size'], maxPrecision: 1).', '.Carbon::createFromTimestamp($entry['modified_at'], config('app.timezone'))->toDateString().')';
    }
}
