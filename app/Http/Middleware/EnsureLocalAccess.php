<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hanya PC ini yang boleh membuka aplikasi, termasuk halaman loginnya.
 */
class EnsureLocalAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        // REMOTE_ADDR dibaca langsung supaya header penerusan tidak bisa memalsukannya.
        $isThisPc = in_array($request->server('REMOTE_ADDR'), ['127.0.0.1', '::1'], true);

        abort_unless($isThisPc && in_array($request->getHost(), config('chat.hosts'), true), 403);

        return $next($request);
    }
}
