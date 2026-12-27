<?php

use App\Http\Middleware\EnsureLocalAccess;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->web(
            append: [HandleInertiaRequests::class],
            prepend: [EnsureLocalAccess::class],
        );
        // Spasi di awal dan akhir berkas skill adalah bagian dari isinya.
        $middleware->trimStrings(except: ['files.*.content']);
        $middleware->redirectTo(guests: '/login', users: '/');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

// Aplikasi hasil pemasangan menyimpan datanya di luar folder program.
if ($data = getenv('CHATBOT_DATA')) {
    $app->useEnvironmentPath($data)->useStoragePath($data.DIRECTORY_SEPARATOR.'storage');
}

return $app;
