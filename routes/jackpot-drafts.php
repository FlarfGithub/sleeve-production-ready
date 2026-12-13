<?php

use App\Http\Controllers\JackpotDraftController;
use App\Http\Middleware\OwnsWorkspaceResource;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'throttle:60,1,jackpot-draft:', OwnsWorkspaceResource::class])
    ->controller(JackpotDraftController::class)->group(function () {
        Route::get('/api/v1/releases/{releaseId}/jackpot/draft', 'show')->whereNumber('releaseId');
        Route::put('/api/v1/releases/{releaseId}/jackpot/draft', 'update')->whereNumber('releaseId');
    });

Route::middleware(['auth', 'verified', OwnsWorkspaceResource::class])
    ->prefix('/api/v1/releases/{releaseId}/jackpot')->whereNumber('releaseId')
    ->controller(\App\Http\Controllers\JackpotStudioController::class)->group(function () {
        Route::post('/story', 'story')->middleware('throttle:10,1,studio-story:');
        Route::post('/mockup','mockup')->middleware('throttle:12,1,studio-mockup:');
        Route::get('/requests','requests')->middleware('throttle:60,1,studio-history:');
        Route::post('/requests','generate')->middleware('throttle:10,10,studio-create:');
        Route::post('/requests/{attempt}/check','reconcile')->whereNumber('attempt')->middleware('throttle:24,1,studio-check:');
        Route::get('/sources', 'sources')->middleware('throttle:30,1,studio-sources:');
        Route::get('/frame', 'preview')->middleware('throttle:90,1,studio-preview:');
        Route::get('/focus','focus')->middleware('throttle:20,1,studio-focus:');
        Route::post('/tracking','tracking')->middleware('throttle:12,1,studio-tracking:');
        Route::get('/video-sync','videoSync')->middleware('throttle:16,1,studio-sync:');
        Route::get('/beats','beats')->middleware('throttle:20,1,studio-beats:');
        Route::get('/evidence', 'direction')->middleware('throttle:20,1,studio-media:');
        Route::post('/plan', 'direction')->middleware('throttle:6,10,studio-plan:');
        Route::post('/lyric-timing','lyricTiming')->middleware('throttle:6,10,studio-lyrics:');
        Route::post('/speech', 'speech')->middleware('throttle:6,10,studio-speech:');
    });

Route::middleware(['auth', 'verified', OwnsWorkspaceResource::class])
    ->prefix('/api/v1/releases/{releaseId}/jackpot/pairs')->whereNumber('releaseId')
    ->controller(\App\Http\Controllers\JackpotPairController::class)->group(function () {
        Route::get('/', 'index')->middleware('throttle:60,1,pair-status:');
        Route::post('/', 'create')->middleware('throttle:8,10,pair-start:');
        Route::get('/{attempt}/{variant}', 'media')->whereNumber('attempt')->whereIn('variant',['A','B'])
            ->middleware('throttle:120,1,pair-media:');
    });
