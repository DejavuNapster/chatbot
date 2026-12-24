<?php

use App\Http\Controllers\ProviderController;
use App\Http\Controllers\ProviderModelController;
use App\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', fn () => Inertia::render('Chat'))->name('chat.index');

Route::post('/uploads', [UploadController::class, 'store'])->name('uploads.store');
Route::get('/uploads/{upload}', [UploadController::class, 'show'])->name('uploads.show');

Route::prefix('settings')->group(function () {
    Route::get('/', [ProviderController::class, 'index'])->name('settings');
    Route::post('/providers', [ProviderController::class, 'store'])->name('providers.store');
    Route::patch('/providers/{provider}', [ProviderController::class, 'update'])->name('providers.update');
    Route::delete('/providers/{provider}', [ProviderController::class, 'destroy'])->name('providers.destroy');
    Route::post('/providers/{provider}/test', [ProviderController::class, 'test'])->name('providers.test');
    Route::post('/providers/{provider}/fetch-models', [ProviderController::class, 'fetchModels'])->name('providers.fetch-models');
    Route::post('/providers/{provider}/models', [ProviderModelController::class, 'store'])->name('models.store');
    Route::patch('/models/{model}', [ProviderModelController::class, 'update'])->name('models.update');
    Route::delete('/models/{model}', [ProviderModelController::class, 'destroy'])->name('models.destroy');
});
