<?php

namespace App\Http\Controllers;

use Symfony\Component\HttpFoundation\StreamedResponse;

abstract class Controller
{
    /**
     * Kirim kejadian satu per satu, dan selesaikan pekerjaannya walaupun halamannya ditutup.
     *
     * @param  iterable<int, array<string, mixed>>  $events
     */
    protected function streamEvents(iterable $events): StreamedResponse
    {
        $this->finishEvenIfClosed();

        return response()->stream(function () use ($events) {
            foreach ($events as $event) {
                yield 'data: '.json_encode($event, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)."\n\n";
            }
        }, headers: [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache, no-transform',
        ]);
    }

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
