<?php

namespace App\Files;

enum FileAction: string
{
    /** Termasuk mengganti nama. */
    case Move = 'move';
    case Copy = 'copy';

    /** Selalu ke Recycle Bin. */
    case Delete = 'delete';
    case MakeFolder = 'make_folder';
    case Write = 'write';
}
