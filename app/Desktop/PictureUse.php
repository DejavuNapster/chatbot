<?php

namespace App\Desktop;

/**
 * Kapan jendela ditangkap sebagai gambar.
 */
enum PictureUse: string
{
    /** Hanya kalau aplikasinya tidak memberi tahu Windows apa isinya. */
    case WhenNeeded = 'auto';

    /** Diminta model, karena teksnya tidak cukup. */
    case Always = 'always';
}
