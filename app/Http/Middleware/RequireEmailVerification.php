<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequireEmailVerification
{
    public function handle(Request $request, Closure $next): Response
    {
        if (config('auth.email_verification_required') && ! $request->user()?->hasVerifiedEmail()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Adresa de email nu este verificată.',
                    'email_verified' => false,
                ], 403);
            }

            return redirect()->guest(route('verification.notice'));
        }

        return $next($request);
    }
}
