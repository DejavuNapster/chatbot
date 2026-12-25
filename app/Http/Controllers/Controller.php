<?php

namespace App\Http\Controllers;

abstract class Controller
{
    /**
     * Pekerjaan yang berhenti di tengah jalan sulit dipahami, jadi menutup tab tidak menghentikannya.
     * Batas 30 detik bawaan PHP juga terlalu pendek untuk model AI, memindahkan file besar, dan perintah.
     */
    protected function finishEvenIfClosed(): void
    {
        ignore_user_abort(true);
        set_time_limit(0);
    }
}
