<?php

use App\Http\Controllers\AlbumController;
use Illuminate\Support\Facades\Route;

Route::controller(AlbumController::class)
    ->where(['album' => '[0-9]{1,18}', 'track' => '[0-9]{1,18}'])->group(function () {
        Route::get('/', 'index')->name('albums.index');
        Route::post('/', 'store');
        Route::get('/{album}', 'show');
        Route::patch('/{album}', 'update');
        Route::delete('/{album}', 'destroy');
        Route::get('/{album}/preview', 'show');
        Route::post('/{album}/ready', 'ready');
        Route::post('/{album}/distribution', 'distribute');
        Route::post('/{album}/cover', 'uploadCover');
        Route::get('/{album}/cover', 'cover');
        Route::get('/{album}/cover/layers/{layer}', 'coverLayer')->whereIn('layer', ['photo', 'logo']);
        Route::post('/{album}/tracks', 'addTrack');
        Route::put('/{album}/tracks', 'uploadTrack');
        Route::put('/{album}/tracks/order', 'reorder');
        Route::patch('/{album}/tracks/{track}', 'renameTrack');
        Route::post('/{album}/tracks/{track}/mastering', 'mastering');
        Route::delete('/{album}/tracks/{track}', 'removeTrack');
        Route::get('/{album}/tracks/{track}/audio', 'audio');
        Route::get('/{album}/tracks/{track}/waveform', 'waveform')->middleware('throttle:30,1,album-waveform:');
    });
