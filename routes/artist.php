<?php

use App\Http\Controllers\ArtistController;
use Illuminate\Support\Facades\Route;

Route::get('/artists/{token}', [ArtistController::class, 'page'])
    ->where('token', '[A-Za-z0-9]{32}')->middleware('throttle:60,1,artist-page:')->name('artist.page');

Route::controller(\App\Http\Controllers\ArtistSiteController::class)->where(['token'=>'[A-Za-z0-9]{32}'])->group(function () {
    Route::get('/artists/{token}/go/{slot}/{hub}', 'promotion')->whereIn('slot',['banner','hero','popup'])
        ->where('hub','[A-Za-z0-9]{32}')->middleware('throttle:60,1,artist-promotion:');
    Route::get('/artists/{token}/merch/{product}', 'mockup')->whereNumber('product')->middleware('throttle:120,1,artist-products:');
    Route::post('/artists/{token}/city', 'city')->middleware('throttle:6,10,artist-city:');
});

Route::middleware(['auth', 'verified', 'throttle:60,1,artist-workspace:'])->controller(ArtistController::class)->group(function () {
    Route::get('/workspace/artist', 'settings');
    Route::put('/api/v1/artist', 'update');
    Route::post('/api/v1/artist/publish', 'publish')->middleware('throttle:10,10,artist-publish:');
    Route::delete('/api/v1/artist/publish', 'unpublish');
});

require __DIR__.'/jackpot-drafts.php';
