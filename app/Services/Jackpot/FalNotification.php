<?php

namespace App\Services\Jackpot;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

final class FalNotification
{
    public static function url(int $attempt): ?string
    {
        $origin = rtrim((string)config('sleeve-ai.fal.callback_origin'),'/');
        if (!$origin || !filled(config('sleeve-ai.fal.callback_user')) || !extension_loaded('sodium')
            || !preg_match('~\Ahttps://[a-zA-Z0-9.-]+\z~D',$origin)) return null;
        $proof = hash_hmac('sha256',"fal:insert:$attempt",config('app.key'));
        return $origin."/api/providers/fal/$attempt/$proof";
    }

    public static function verify(Request $request, int $attempt, string $proof): array
    {
        $url = self::url($attempt);
        abort_unless($url && hash_equals(basename($url),$proof),404);
        $id = (string)$request->header('X-Fal-Webhook-Request-Id');
        $user = (string)$request->header('X-Fal-Webhook-User-Id');
        $time = (string)$request->header('X-Fal-Webhook-Timestamp');
        $signature = (string)$request->header('X-Fal-Webhook-Signature');
        abort_unless(Str::isUuid($id) && hash_equals((string)config('sleeve-ai.fal.callback_user'),$user)
            && ctype_digit($time) && abs(now()->timestamp-(int)$time)<=300
            && strlen($signature)===128 && ctype_xdigit($signature),403);
        $raw = $request->getContent();
        abort_if(strlen($raw)>1048576,413);
        $message = implode("\n",[$id,$user,$time,hash('sha256',$raw)]);
        $keys = Cache::remember('fal:callback:keys',now()->addHours(4),function () {
            $keys = Http::withoutRedirecting()->timeout(5)->get('https://rest.fal.ai/.well-known/jwks.json')->throw()->json('keys');
            abort_unless(is_array($keys)&&$keys,503);
            return $keys;
        });
        foreach ($keys as $key) {
            $bytes = base64_decode(strtr($key['x']??'','-_','+/'),true);
            if (!$bytes || strlen($bytes)!==SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES
                || !sodium_crypto_sign_verify_detached(hex2bin($signature),$message,$bytes)) continue;
            $data = json_decode($raw,true);
            abort_unless(($data['request_id']??null)===$id && in_array($data['status']??null,['OK','ERROR'],true),422);
            return [$id,$data['status']];
        }
        abort(403);
    }
}
