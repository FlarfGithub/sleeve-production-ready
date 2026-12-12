<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class VerifyCaptcha
{
    public static function siteKey(): string
    {
        $key = config('services.hcaptcha.site_key');
        $secret = config('services.hcaptcha.secret');
        abort_if(blank($key) || blank($secret) || (app()->isProduction() && $secret === '0x'.str_repeat('0', 40)), 503, 'hCaptcha nu este configurat.');
        return $key;
    }

    public function handle(Request $request, Closure $next): Response
    {
        $data = $request->validate(['captcha_token' => ['required','string','max:8192']]);
        $key = self::siteKey();
        try {
            $response = Http::asForm()->timeout(6)->withoutRedirecting()->post('https://api.hcaptcha.com/siteverify', [
                'sitekey' => $key,
                'secret' => config('services.hcaptcha.secret'),
                'response' => $data['captcha_token'],
                'remoteip' => $request->ip(),
            ]);
        } catch (ConnectionException) {
            abort(503, 'hCaptcha nu răspunde. Încearcă din nou.');
        }
        if (!$response->successful() || $response->json('success') !== true) {
            throw ValidationException::withMessages(['captcha_token'=>'Verificarea hCaptcha a eșuat.']);
        }
        return $next($request);
    }
}
