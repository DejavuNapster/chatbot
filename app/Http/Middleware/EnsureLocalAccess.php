<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Aplikasi ini tidak punya halaman login, jadi hanya PC ini yang boleh membukanya.
 */
class EnsureLocalAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        // REMOTE_ADDR dibaca langsung supaya header penerusan tidak bisa memalsukannya.
        $isThisPc = in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true);

        abort_unless($isThisPc && in_array($request->getHost(), config('chat.hosts'), true), 403);

        Auth::setUser(User::query()->firstOrCreate(
            ['email' => 'lokal@chatbot.test'],
            ['name' => 'Pengguna lokal', 'password' => Str::random(40)],
        ));

        return $next($request);
    }
}
