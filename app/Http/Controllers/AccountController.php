<?php

namespace App\Http\Controllers;

use App\Ai\ProviderDriver;
use App\Programs\AccountProgram;
use App\Programs\AccountPrograms;
use App\Programs\ProgramFailed;
use Illuminate\Http\JsonResponse;

/**
 * Login dan sisa jatah langganan, menurut program resminya.
 */
class AccountController extends Controller
{
    public function __construct(private readonly AccountPrograms $programs) {}

    public function show(ProviderDriver $driver): JsonResponse
    {
        return response()->json($this->program($driver)->status());
    }

    /**
     * Mulai login di program resminya, lalu tunggu sampai pengguna menyelesaikannya di browser.
     */
    public function signIn(ProviderDriver $driver): JsonResponse
    {
        $program = $this->program($driver);
        $this->finishEvenIfClosed();

        try {
            return response()->json($program->signIn());
        } catch (ProgramFailed $exception) {
            return response()->json(['message' => $exception->error->message], 422);
        }
    }

    public function usage(ProviderDriver $driver): JsonResponse
    {
        return response()->json(['usage' => $this->program($driver)->usage()]);
    }

    private function program(ProviderDriver $driver): AccountProgram
    {
        return $this->programs->for($driver) ?? abort(404);
    }
}
