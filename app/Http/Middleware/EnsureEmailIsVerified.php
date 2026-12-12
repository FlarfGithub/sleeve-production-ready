<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureEmailIsVerified
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (!$request->user() || !$request->user()->emailVerificationSatisfied()) {
            return response()->json([
                'message' => 'Adresa de email nu este verificată.',
                'email_verified' => false,
            ], 403);
        }

        if ($request->user()->isLocked()) {
            return response()->json(['message' => 'Cont blocat.'], 403);
        }

        return $next($request);
    }
}
