<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        if (app()->isProduction() && $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000');
        }
        if ($request->is('api/auth/*', 'api/token/auth/*', 'api/demo/*', 'api/v1/*', 'api/workspace/*', 'workspace', 'workspace/*', 'account', 'login', 'register',
            'forgot-password', 'reset-password/*', 'verify-email', 'verify-email/*', 'two-factor', 'hub/*', 'events/*', 'r/*')) {
            $response->headers->set('Cache-Control', 'private, no-store');
        }
        return $response;
    }
}
