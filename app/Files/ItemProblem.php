<?php

namespace App\Files;

use RuntimeException;

/**
 * Satu langkah tidak dijalankan. Pesannya ditampilkan kepada pengguna dan model.
 */
class ItemProblem extends RuntimeException
{
    private function __construct(string $message, public readonly PlanItemStatus $status)
    {
        parent::__construct($message);
    }

    /** Keadaannya tidak lagi sama dengan yang disetujui pengguna. */
    public static function skipped(string $message): self
    {
        return new self($message, PlanItemStatus::Skipped);
    }

    public static function failed(string $message): self
    {
        return new self($message, PlanItemStatus::Failed);
    }
}
