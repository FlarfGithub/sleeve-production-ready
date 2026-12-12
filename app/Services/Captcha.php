<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Http\Client\ConnectionException;

final class Captcha
{
    public static function verify(string $token): bool
    {
        if (app()->environment('local') && blank(config('services.hcaptcha.secret')) && config('services.hcaptcha.local_bypass')) {
            return true;
        }
        $secret = config('services.hcaptcha.secret');
        $key = config('services.hcaptcha.site_key');
        if (blank($secret) || blank($key) || $token === '' || (app()->isProduction() && $secret === '0x'.str_repeat('0', 40))) return false;
        try {
            $response = Http::asForm()->timeout(6)->withoutRedirecting()->post('https://api.hcaptcha.com/siteverify', [
                'sitekey' => $key,
                'secret' => $secret,
                'response' => $token,
                'remoteip' => request()->ip(),
            ]);
        } catch (ConnectionException) {
            return false;
        }

        if (!$response->successful()) {
            return false;
        }

        return $response->json('success') === true;
    }
}
