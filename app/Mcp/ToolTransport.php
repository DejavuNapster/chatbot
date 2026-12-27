<?php

namespace App\Mcp;

enum ToolTransport: string
{
    /** Program di PC ini, berbicara lewat stdin dan stdout. */
    case Program = 'program';

    /** Alamat web. */
    case Web = 'web';
}
