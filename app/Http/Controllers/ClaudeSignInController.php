<?php

namespace App\Http\Controllers;

use App\Claude\ClaudeFailed;
use App\Claude\ClaudeProgram;
use Illuminate\Http\JsonResponse;

class ClaudeSignInController extends Controller
{
    public function __construct(private readonly ClaudeProgram $claude) {}

    public function show(): JsonResponse
    {
        return response()->json($this->claude->status());
    }

    /**
     * Mulai login di Claude Code, lalu tunggu sampai pengguna menyelesaikannya di browser.
     */
    public function store(): JsonResponse
    {
        $this->finishEvenIfClosed();

        try {
            return response()->json($this->claude->signIn());
        } catch (ClaudeFailed $exception) {
            return response()->json(['message' => $exception->error->message], 422);
        }
    }
}
