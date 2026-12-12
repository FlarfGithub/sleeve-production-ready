<?php

use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Middleware\EnsureEmailIsVerified;
use App\Http\Middleware\VerifyCaptcha;
use Illuminate\Support\Facades\Route;

Route::prefix('token/auth')->group(function () {
    Route::get('captcha', fn () => ['site_key' => VerifyCaptcha::siteKey()]);
    Route::middleware(VerifyCaptcha::class)->group(function () {
        Route::post('register', [AuthController::class,'register'])->middleware('throttle:6,60,register');
        Route::post('login', [AuthController::class,'login'])->middleware('throttle:10,15,login');
        Route::post('resend-verification', [AuthController::class,'resendVerification'])->middleware('throttle:6,60,resend');
        Route::post('forgot-password', [PasswordResetController::class,'sendResetLink'])->middleware('throttle:6,60,forgot');
    });
    Route::post('verify-email', [AuthController::class,'verifyEmail'])->middleware('throttle:10,1,verify');
    Route::post('reset-password', [PasswordResetController::class,'reset'])->middleware('throttle:5,1,reset');
    Route::post('verify-2fa', [AuthController::class,'verify2FA'])->middleware('throttle:10,5,challenge');

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('logout', [AuthController::class,'logout']);
        Route::middleware(EnsureEmailIsVerified::class)->group(function () {
            Route::get('me', [AuthController::class,'me']);
            Route::post('change-password', [PasswordResetController::class,'change'])->middleware('throttle:5,5,change');
            Route::prefix('2fa')->controller(TwoFactorController::class)->middleware('throttle:10,5,security')->group(function () {
                Route::post('enable','enable');
                Route::post('confirm','confirm');
                Route::post('disable','disable');
                Route::post('recovery-codes/regenerate','regenerateRecoveryCodes');
            });
        });
    });
});
