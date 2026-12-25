<?php

namespace App\Programs;

use IteratorAggregate;
use Laravel\Ai\Streaming\Events\StreamEvent;

/**
 * Satu jawaban dari program resmi. Kejadiannya sama dengan aliran dari SDK.
 *
 * @extends IteratorAggregate<int, StreamEvent|Waiting>
 */
interface ProgramAnswer extends IteratorAggregate
{
    /** Benar kalau ada usulan yang menunggu keputusan pengguna. */
    public function isPaused(): bool;

    /**
     * Langkah jawaban ini, dalam bentuk yang disimpan SDK.
     *
     * @return list<array<string, mixed>>
     */
    public function steps(): array;

    /**
     * Akhiri prosesnya dan hapus sisanya. Wajib dipanggil kalau jawabannya tidak dibaca sampai selesai: PHP tidak selalu
     * menjalankan finally di generator bersarang yang ditinggalkan. Aman dipanggil lebih dari sekali.
     */
    public function stop(): void;
}
