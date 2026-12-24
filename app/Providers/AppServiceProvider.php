<?php

namespace App\Providers;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Guzzle memutus aliran yang diam 60 detik, padahal model lokal bisa butuh lebih lama untuk dimuat.
        Http::globalOptions(['read_timeout' => config('chat.request_timeout')]);
    }
}
