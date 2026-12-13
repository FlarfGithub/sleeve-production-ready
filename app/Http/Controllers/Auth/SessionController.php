<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\TwoFactorSecret;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth, Crypt, DB, Hash, Http, Password, RateLimiter};
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

final class SessionController extends Controller
{
    private function email(Request $request): string
    {
        $input = $request->input('email');
        if (is_string($input)) $request->merge(['email' => Str::lower(trim($input))]);
        return $request->validate(['email' => 'required|email|max:254'])['email'];
    }

    private function passwordRules(): array
    {
        $rule = PasswordRule::min(15);
        if (!app()->environment('testing')) $rule->uncompromised();
        return ['required', 'string', 'max:128', 'confirmed', $rule, function ($attribute, $value, $fail) { if (is_string($value) && strlen($value) > 72 && config('hashing.driver', 'bcrypt') === 'bcrypt') $fail('Parola depășește limita de 72 bytes.'); }];
    }

    private function captcha(Request $request): void
    {
        if (app()->environment('local') && config('services.hcaptcha.local_bypass') && !config('services.hcaptcha.secret')) return;
        $token = $request->validate(['captcha_token' => 'required|string|max:4096'])['captcha_token'];
        $secret = config('services.hcaptcha.secret');
        $sitekey = config('services.hcaptcha.site_key');
        abort_unless($secret && $sitekey, 503, 'Verificarea CAPTCHA nu este configurată.');
        try {
            $response = Http::asForm()->connectTimeout(3)->timeout(7)->post('https://api.hcaptcha.com/siteverify', [
                'secret' => $secret, 'sitekey' => $sitekey, 'response' => $token, 'remoteip' => $request->ip(),
            ]);
            $ok = $response->successful() && $response->json('success') === true;
        } catch (\Exception $e) { $ok = false; }
        if (!$ok) throw ValidationException::withMessages(['captcha_token' => 'Verificarea CAPTCHA a eșuat. Încearcă din nou.']);
    }

    private function loginResponse(Request $request, User $user, bool $remember = false)
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $request->ip()])->save();
        RateLimiter::clear('login:'.hash('sha256', $user->email.'|'.$request->ip()));
        $intended = $request->session()->pull('url.intended');
        $verification = is_string($intended) ? parse_url($intended) : false;
        $path = $verification['path'] ?? '';
        if ($path === '/workspace/subscription') {
            $request->session()->put('subscription.return', true);
        }
        if (!$user->emailVerificationSatisfied()
            && preg_match('~^/verify-email/'.preg_quote((string) $user->id, '~').'/[a-f0-9]{40}$~D', $path)
            && isset($verification['query'])) {
            return response()->json(['redirect' => $path.'?'.$verification['query']]);
        }

        return response()->json(['redirect' => $user->emailVerificationSatisfied() ? self::verifiedDestination($request) : '/verify-email']);
    }

    public static function verifiedDestination(Request $request): string
    {
        if ($request->session()->pull('subscription.return')) {
            return '/workspace/subscription';
        }
        $path = $request->session()->pull('ticket.return');
        return is_string($path) && preg_match('~^/(?:events|shows)/[A-Za-z0-9]{32}(?:\?via=[A-Za-z0-9]{32})?$~D', $path) ? $path : '/workspace';
    }

    public function register(Request $request)
    {
        $email = $this->email($request);
        $data = $request->validate(['name' => 'required|string|max:100', 'password' => $this->passwordRules(), 'terms_accepted' => 'accepted']);
        $this->captcha($request);
        // Generic result avoids email-address enumeration and supports resend.
        if (User::where('email', $email)->exists()) return response()->json(['message' => 'Dacă ai deja un cont, autentifică-te sau resetează parola.']);
        try {
            $user = User::create(['name' => $data['name'], 'email' => $email, 'password' => $data['password']]);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            return response()->json(['message' => 'Dacă ai deja un cont, autentifică-te sau resetează parola.']);
        }
        if (config('auth.email_verification_required')) {
            $user->sendEmailVerificationNotification();
        }
        return $this->loginResponse($request, $user);
    }

    public function login(Request $request)
    {
        $email = $this->email($request);
        $data = $request->validate(['password' => 'required|string|max:128', 'remember' => 'sometimes|boolean']);
        $password = $data['password'];
        $remember = (bool) ($data['remember'] ?? false);
        $this->captcha($request);
        $key = 'login:'.hash('sha256', $email.'|'.$request->ip());
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429, 'Prea multe încercări.');
        RateLimiter::hit($key, 300);
        $user = User::where('email', $email)->first();
        $valid = app(\Illuminate\Support\Timebox::class)->call(function ($timebox) use ($user, $password) {
            return $user && $this->acceptablePasswordLength($password) && Hash::check($password, $user->password) && !$user->isLocked();
        }, 350000);
        if (!$valid) throw ValidationException::withMessages(['email' => 'Datele de autentificare sunt incorecte.']);
        if (Hash::needsRehash($user->password)) $user->forceFill(['password' => $password])->save();
        if ($user->two_factor_enabled) {
            $request->session()->regenerate();
            $request->session()->put('mfa.pending', ['id' => $user->id, 'until' => now()->addMinutes(5)->timestamp, 'password' => hash('sha256', $user->password), 'remember' => $remember]);
            return response()->json(['redirect' => '/two-factor']);
        }
        return $this->loginResponse($request, $user, $remember);
    }

    public function challenge(Request $request)
    {
        $code = $request->validate(['code' => 'required|string|max:32'])['code'];
        $pending = $request->session()->get('mfa.pending');
        abort_unless($pending && $pending['until'] >= time(), 401, 'Sesiune expirată.');
        $user = User::find($pending['id']);
        abort_unless($user && !$user->isLocked() && $user->two_factor_enabled && hash_equals($pending['password'], hash('sha256', $user->password)), 401);
        $key = 'mfa:'.$user->id;
        abort_if(RateLimiter::tooManyAttempts($key, 5), 429);
        RateLimiter::hit($key, 300);
        if (!$this->consumeCode($user, $code)) throw ValidationException::withMessages(['code' => 'Cod invalid sau deja utilizat.']);
        RateLimiter::clear($key);
        $request->session()->forget('mfa.pending');
        return $this->loginResponse($request, $user, (bool) ($pending['remember'] ?? false));
    }

    private function consumeCode(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code) {
            $factor = TwoFactorSecret::where('user_id', $user->id)->where('enabled', true)->lockForUpdate()->first();
            if (!$factor) return false;
            if (preg_match('/^\d{6}$/D', $code)) {
                $step = app(Google2FA::class)->verifyKeyNewer(Crypt::decryptString($factor->encrypted_secret), $code, (int) $factor->last_used_step, 1);
                if ($step === false) return false;
                $factor->forceFill(['last_used_step' => $step])->save();
                return true;
            }
            $codes = $factor->recovery_codes ?? [];
            if (!is_array($codes)) return false;
            foreach ($codes as $index => $hash) {
                if (hash_equals($hash, hash('sha256', strtoupper(trim($code))))) {
                    unset($codes[$index]);
                    $factor->forceFill(['recovery_codes' => array_values($codes)])->save();
                    return true;
                }
            }
            return false;
        });
    }

    private function acceptablePasswordLength(string $password): bool
    {
        return config('hashing.driver', 'bcrypt') !== 'bcrypt' || strlen($password) <= 72;
    }

    private function confirmPassword(Request $request): void
    {
        $password = $request->validate(['current_password' => 'required|string|max:128'])['current_password'];
        if (!$this->acceptablePasswordLength($password) || !Hash::check($password, $request->user()->password)) throw ValidationException::withMessages(['current_password' => 'Parola curentă este incorectă.']);
    }

    public function beginMfa(Request $request)
    {
        $this->confirmPassword($request);
        abort_if($request->user()->two_factor_enabled, 409);
        $secret = app(Google2FA::class)->generateSecretKey(32);
        $request->session()->put('mfa.enrollment', ['secret' => Crypt::encryptString($secret), 'until' => now()->addMinutes(10)->timestamp]);
        return response()->json(['secret' => $secret]);
    }

    public function enableMfa(Request $request)
    {
        $this->confirmPassword($request);
        $code = $request->validate(['code' => 'required|digits:6'])['code'];
        $pending = $request->session()->get('mfa.enrollment');
        abort_unless($pending && $pending['until'] >= time(), 422, 'Configurarea a expirat.');
        $step = app(Google2FA::class)->verifyKeyNewer(Crypt::decryptString($pending['secret']), $code, 0, 1);
        if ($step === false) throw ValidationException::withMessages(['code' => 'Cod invalid.']);
        $codes = array_map(fn () => strtoupper(bin2hex(random_bytes(12))), range(1, 8));
        DB::transaction(function () use ($request, $pending, $step, $codes) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            abort_if($user->two_factor_enabled, 409);
            $factor = TwoFactorSecret::firstOrNew(['user_id' => $user->id]);
            $factor->forceFill(['encrypted_secret' => $pending['secret'], 'enabled' => true, 'enabled_at' => now(), 'last_used_step' => $step, 'recovery_codes' => array_map(fn ($code) => hash('sha256', $code), $codes)])->save();
            $user->forceFill(['two_factor_enabled' => true])->save();
        });
        $request->session()->forget('mfa.enrollment');
        $this->revokeOtherSessions($request->user(), $request->session()->getId());
        return response()->json(['recovery_codes' => $codes]);
    }

    public function disableMfa(Request $request)
    {
        $this->confirmPassword($request);
        $code = $request->validate(['code' => 'required|string|max:32'])['code'];
        $user = $request->user();
        abort_unless($this->consumeCode($user, $code), 422, 'Cod invalid sau deja utilizat.');
        DB::transaction(function () use ($user) {
            $user->twoFactorSecret()->delete();
            $user->forceFill(['two_factor_enabled' => false])->save();
        });
        $this->revokeOtherSessions($user, $request->session()->getId());
        return response()->json(['message' => 'Autentificarea în doi pași a fost dezactivată.']);
    }

    public function resend(Request $request)
    {
        if (!config('auth.email_verification_required')) {
            return response()->json(['message' => 'Verificarea emailului este dezactivată temporar.']);
        }

        if (!$request->user()->hasVerifiedEmail()) {
            $request->user()->sendEmailVerificationNotification();
        }
        return response()->json(['message' => 'Verifică inbox-ul și folderul spam.']);
    }

    public function forgot(Request $request)
    {
        $email = $this->email($request);
        $this->captcha($request);
        Password::sendResetLink(['email' => $email]);
        return response()->json(['message' => 'Dacă adresa este înregistrată, vei primi un link de resetare.']);
    }

    public function reset(Request $request)
    {
        $email = $this->email($request);
        $data = $request->validate(['token' => 'required|string|max:128', 'password' => $this->passwordRules()]);
        $status = Password::reset(['email' => $email, 'token' => $data['token'], 'password' => $data['password'], 'password_confirmation' => $request->input('password_confirmation')], function (User $user, string $password) {
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60), 'password_changed_at' => now()])->save();
            $this->revokeOtherSessions($user);
            event(new PasswordReset($user));
        });
        if ($status !== Password::PasswordReset) throw ValidationException::withMessages(['email' => 'Link invalid sau expirat.']);
        return response()->json(['redirect' => '/login']);
    }

    public function changePassword(Request $request)
    {
        $this->confirmPassword($request);
        $password = $request->validate(['password' => $this->passwordRules()])['password'];
        $user = $request->user();
        if ($user->two_factor_enabled && !$this->consumeCode($user, $request->validate(['code' => 'required|string|max:32'])['code'])) throw ValidationException::withMessages(['code' => 'Cod invalid.']);
        $user->forceFill(['password' => $password, 'remember_token' => Str::random(60), 'password_changed_at' => now()])->save();
        $this->revokeOtherSessions($user, $request->session()->getId());
        $request->session()->regenerate();
        return response()->json(['message' => 'Parola a fost actualizată.', 'csrf_token' => $request->session()->token()]);
    }

    private function revokeOtherSessions(User $user, ?string $except = null): void
    {
        $query = DB::table('sessions')->where('user_id', $user->id);
        if ($except) $query->where('id', '!=', $except);
        $query->delete();
        $user->tokens()->delete();
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        return response()->json(['redirect' => '/']);
    }
}
