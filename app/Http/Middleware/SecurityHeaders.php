<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Membatasi apa yang boleh dilakukan browser dengan halaman aplikasi ini.
 */
class SecurityHeaders
{
    private const POLICY = [
        "default-src 'self'",
        // Vue dan Inertia menulis gaya langsung di halaman.
        "style-src 'self' 'unsafe-inline'",
        "img-src 'self' data: blob:",
        "object-src 'none'",
        "base-uri 'self'",
        "form-action 'self'",
        "frame-ancestors 'none'",
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->add([
            // Situs lain tidak bisa menampilkan aplikasi ini di dalam halamannya, lalu memancing klik persetujuan.
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
        ]);
        $response->headers->addCacheControlDirective('no-store');

        // Server pengembangan Vite memuat skrip dari alamat lain.
        if (! Vite::isRunningHot()) {
            $response->headers->set('Content-Security-Policy', implode('; ', self::POLICY));
        }

        return $response;
    }
}
