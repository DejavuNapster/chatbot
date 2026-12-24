<?php

namespace App\Uploads\Readers;

interface DocumentReader
{
    /**
     * Baca dokumen sepotong demi sepotong, supaya pembacaan bisa berhenti saat batas tercapai.
     *
     * @return iterable<int, string>
     */
    public function read(string $path): iterable;
}
