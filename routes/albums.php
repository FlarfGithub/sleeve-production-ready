<?php

use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->prefix('v1/albums')->group(__DIR__.'/album-actions.php');