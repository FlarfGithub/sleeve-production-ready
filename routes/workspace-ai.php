<?php

use App\Http\Controllers\WorkspaceAiController;
use Illuminate\Support\Facades\Route;

Route::prefix('releases/{releaseId}/ai')->whereNumber('releaseId')->controller(WorkspaceAiController::class)
    ->group(function () {
        Route::get('/', 'options');
        Route::post('/cover-draft/{requestId}', 'coverResult')->whereUuid('requestId')
            ->middleware('throttle:15,1,workspace-ai-result:');
        Route::post('/{action}', 'submit')->whereIn('action', ['brief', 'cover-draft', 'transcribe'])
            ->middleware('throttle:6,10,workspace-ai:');
    });
