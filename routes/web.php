<?php

use App\Http\Controllers\ChatController;
use App\Http\Controllers\ProviderController;
use App\Http\Controllers\ProviderModelController;
use App\Http\Controllers\TurnController;
use App\Http\Controllers\UploadController;
use Illuminate\Support\Facades\Route;

Route::get('/', [ChatController::class, 'index'])->name('chat.index');
Route::get('/c/{conversation}', [ChatController::class, 'show'])->name('chat.show');
Route::patch('/c/{conversation}', [ChatController::class, 'update'])->name('chat.update');
Route::delete('/c/{conversation}', [ChatController::class, 'destroy'])->name('chat.destroy');

Route::post('/turns', [TurnController::class, 'store'])->name('turns.store');
Route::post('/c/{conversation}/retry', [TurnController::class, 'retry'])->name('turns.retry');
Route::post('/turns/{turn}/stop', [TurnController::class, 'stop'])->whereUuid('turn')->name('turns.stop');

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
