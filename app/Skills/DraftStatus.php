<?php

namespace App\Skills;

enum DraftStatus: string
{
    /** Menunggu keputusan pengguna. */
    case Proposed = 'proposed';
    case Saved = 'saved';
    case Discarded = 'discarded';
}
