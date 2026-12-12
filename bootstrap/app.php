<?php

use App\Http\Middleware\CloudHealthTrustHosts;
use App\Http\Middleware\RequireEmailVerification;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\ValidateUploadSize;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\TrustHosts;
use Illuminate\Http\Middleware\ValidatePostSize;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->replace(ValidatePostSize::class, ValidateUploadSize::class);
        $middleware->web(append: [Inertia\Middleware::class]);
        $middleware->redirectUsersTo('/workspace');
        $middleware->alias(['verified' => RequireEmailVerification::class]);
        $middleware->trustHosts(at: fn () => app()->environment(['local', 'testing']) ? ['^localhost$', '^127\.0\.0\.1$'] : ['^'.preg_quote(parse_url(config('app.url'), PHP_URL_HOST) ?: 'localhost', '/').'$'], subdomains: false);
        $middleware->replace(
            TrustHosts::class,
            CloudHealthTrustHosts::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
