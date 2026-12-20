<?php

use App\\Http\\Controllers\\Platform\\PlatformAdminBootstrapController;
use Illuminate\\Support\\Facades\\Route;

Route::prefix('platform')->name('platform.')->group(function (): void {
    Route::get('/bootstrap', [PlatformAdminBootstrapController::class, 'create'])
        ->middleware('throttle:10,1')
        ->name('bootstrap');

    Route::post('/bootstrap', [PlatformAdminBootstrapController::class, 'store'])
        ->middleware('throttle:5,10')
        ->name('bootstrap.store');
});
