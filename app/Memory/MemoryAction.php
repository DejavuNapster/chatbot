<?php

namespace App\Memory;

enum MemoryAction: string
{
    case Save = 'save';
    case Replace = 'replace';
    case Forget = 'forget';
}
