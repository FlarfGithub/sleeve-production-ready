<?php

use App\Http\Controllers\JackpotDraftController;
use App\Http\Middleware\OwnsWorkspaceResource;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'throttle:60,1,jackpot-draft:', OwnsWorkspaceResource::class])
    ->controller(JackpotDraftController::class)->group(function () {
        Route::get('/api/v1/releases/{releaseId}/jackpot/draft', 'show')->whereNumber('releaseId');
        Route::put('/api/v1/releases/{releaseId}/jackpot/draft', 'update')->whereNumber('releaseId');
    });
