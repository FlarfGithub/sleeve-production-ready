<?php

use App\Http\Controllers\DemoController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\DemoAssetController;
use App\Http\Controllers\DemoAttributionController;
use App\Http\Controllers\DemoJackpotController;
use App\Http\Controllers\DemoJobController;
use App\Http\Middleware\OnlyDemoMedia;
use Illuminate\Support\Facades\Route;

Route::post('/providers/fal/{attempt}/{proof}', \App\Http\Controllers\FalNotificationController::class)
    ->whereNumber('attempt')->where('proof','[a-f0-9]{64}')->middleware('throttle:60,1,fal-callback:');

if (app()->environment(['local', 'testing'])) {
    Route::controller(DemoController::class)->prefix('demo')->middleware('throttle:120,1')->group(function () {
        Route::get('/', 'state');
        Route::post('/publish', 'publish');
        Route::post('/reservations', 'reserve');
        Route::post('/demands', 'demand');
    });

    Route::prefix('demo/v1')->middleware([OnlyDemoMedia::class, 'throttle:120,1,demo-media:'])->where(['releaseId' => '[1-9][0-9]{0,17}', 'jobId' => '[1-9][0-9]{0,17}', 'projectId' => '[1-9][0-9]{0,17}'])->group(function () {
        // Asset management
        Route::controller(DemoAssetController::class)->group(function () {
            Route::get('/releases/{releaseId}/assets', 'index');
            Route::post('/releases/{releaseId}/assets', 'upload');
        });

        // Jackpot projects and rendering
        Route::controller(DemoJackpotController::class)->group(function () {
            Route::post('/releases/{releaseId}/jackpot', 'generate');
            Route::get('/jackpot/{projectId}', 'show');
            Route::post('/jackpot/{projectId}/variants/{variantId}/render', 'render');
        });

        // Job status
        Route::get('/jobs/{jobId}', [DemoJobController::class, 'status']);

        // Campaign attribution
        Route::controller(DemoAttributionController::class)->group(function () {
            Route::post('/campaign/links', 'createLink');
            Route::post('/campaign/track', 'trackEvent');
            Route::get('/campaign/analytics/{projectId}', 'analytics');
        });
    });

    Route::get('/r/{opaqueId}', [DemoAttributionController::class, 'redirect'])
        ->where('opaqueId', '[A-Za-z0-9]{16}')->middleware([OnlyDemoMedia::class, 'throttle:90,1']);
}

// Local operator gateway. No provider credential or paid inference is public.
Route::prefix('ai')->controller(AiController::class)->group(function () {
    Route::post('/{operation}', 'submit')->middleware('throttle:6,1');
    Route::get('/{operation}/{requestId}/status', 'status')->middleware('throttle:60,1');
    Route::get('/{operation}/{requestId}/result', 'result')->middleware('throttle:60,1');
});

require __DIR__.'/auth.php';
require __DIR__.'/albums.php';
