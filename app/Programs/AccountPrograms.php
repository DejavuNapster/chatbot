<?php

namespace App\Programs;

use App\Ai\ProviderDriver;
use App\Claude\ClaudeProgram;

class AccountPrograms
{
    public function __construct(private readonly ClaudeProgram $claude) {}

    /** Kosong kalau penyedianya dihubungi lewat alamat dan API key. */
    public function for(ProviderDriver $driver): ?AccountProgram
    {
        return match ($driver) {
            ProviderDriver::ClaudeSubscription => $this->claude,
            default => null,
        };
    }
}
