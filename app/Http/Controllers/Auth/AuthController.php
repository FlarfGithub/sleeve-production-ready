<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\EmailVerificationMail;
use App\Models\EmailVerificationToken;
use App\Models\LoginAttempt;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data=$request->validate([
            'name' => ['required','string','max:255',"regex:/^[\\p{L} '\\-]+$/u"],
            'email' => ['required','string','email','max:255'],
            'password'=>PasswordRules::confirmed(),
            'terms_accepted'=>['required','accepted'],
        ]);
        $email=Str::lower($data['email']);
        $user=User::firstOrCreate(['email'=>$email], ['name'=>$data['name'],'password'=>Hash::make($data['password'])]);
        if ($user->wasRecentlyCreated) {
            $user->password_changed_at=now();
            $user->save();
            if (config('auth.email_verification_required')) {
                $this->sendVerification($user);
            }
        }
        $message = config('auth.email_verification_required')
            ? 'Verifică emailul pentru activare. Dacă ai deja cont, autentifică-te sau cere un link nou.'
            : 'Contul a fost creat. Te poți autentifica.';

        return response()->json(['message'=>$message],201);
    }

    private function createVerificationMail(User $user): EmailVerificationMail
    {
        $token=Str::random(64);
        $user->emailVerificationTokens()->create(['token'=>hash('sha256',$token),'expires_at'=>now()->addDay()]);
        return new EmailVerificationMail($user,$token);
    }

    private function sendVerification(User $user): void
    {
        Mail::to($user->email)->send($this->createVerificationMail($user));
    }

    public function resendVerification(Request $request)
    {
        if (!config('auth.email_verification_required')) {
            return response()->json(['message'=>'Verificarea emailului este dezactivată temporar.']);
        }

        $email=Str::lower($request->validate(['email'=>'required|string|email|max:255'])['email']);
        $pendingMail = RateLimiter::attempt('resend:'.hash('sha256',$email),3,function () use ($email) {
            return DB::transaction(function () use ($email) {
                $user=User::where('email',$email)->lockForUpdate()->first();
                if (!$user || $user->hasVerifiedEmail()) return null;

                $user->emailVerificationTokens()->delete();
                return ['email'=>$user->email,'mail'=>$this->createVerificationMail($user)];
            });
        },3600);
        if (is_array($pendingMail)) Mail::to($pendingMail['email'])->send($pendingMail['mail']);
        return response()->json(['message'=>'Dacă ai un cont neconfirmat, vei primi un link de verificare.']);
    }

    public function verifyEmail(Request $request)
    {
        $token=hash('sha256',$request->validate(['token'=>'required|string|size:64'])['token']);
        DB::transaction(function () use ($token) {
            $id=EmailVerificationToken::where('token',$token)->value('user_id');
            $user=User::lockForUpdate()->find($id);
            if (!$user || $user->hasVerifiedEmail() || !$user->emailVerificationTokens()->where('token',$token)->whereNull('verified_at')->where('expires_at','>',now())->delete()) {
                throw ValidationException::withMessages(['token'=>'Link invalid sau expirat. Cere un link nou.']);
            }
            $user->email_verified=true;
            $user->email_verified_at=now();
            $user->save();
        });
        return response()->json(['message'=>'Email verificat. Te poți autentifica.']);
    }

    public function login(Request $request)
    {
        $data=$request->validate(['email'=>'required|string|email|max:255','password'=>'required|string|max:255','remember'=>'boolean']);
        $email=Str::lower($data['email']);
        $key='login-email:'.hash('sha256',$email);
        abort_if(RateLimiter::tooManyAttempts($key,5),429,'Prea multe încercări. Încearcă mai târziu.');
        $user=User::where('email',$email)->first();
        if (!$user || !Hash::check($data['password'],$user->password)) {
            if (!$user) {
                Hash::make(Str::random(32));
            }
            RateLimiter::hit($key,900);
            $this->logAttempt($request,$email,'invalid_credentials');
            throw ValidationException::withMessages(['email'=>'Email sau parolă incorectă.']);
        }
        return DB::transaction(function () use ($request,$user,$data,$key) {
            $current=User::lockForUpdate()->findOrFail($user->id);
            if ($current->password !== $user->password || $current->isLocked() || !$current->emailVerificationSatisfied()) {
                throw ValidationException::withMessages(['email'=>'Verifică emailul și starea contului înainte de autentificare.']);
            }
            RateLimiter::clear($key);
            $remember=$data['remember'] ?? false;
            if ($current->two_factor_enabled) {
                return $this->challenge($current,$request,$remember);
            }
            return $this->completeLogin($current,$request,$remember);
        });
    }

    private function challenge(User $user,Request $request,bool $remember) {
        $temp=Str::random(64);
        cache()->put('2fa:'.hash('sha256',$temp),[
            'id'=>$user->id,'remember'=>$remember,'binding'=>$this->binding($user,$request),
        ],now()->addMinutes(5));
        return response()->json(['requires_2fa'=>true,'temp_token'=>$temp])->header('Cache-Control','no-store');
    }

    private function binding(User $user,Request $request):string {
        return hash('sha256',serialize([$user->password,$user->twoFactorSecret?->encrypted_secret,$request->ip(),$request->userAgent()]));
    }

    public function verify2FA(Request $request) {
        $data=$request->validate(['temp_token'=>'required|string|size:64','code'=>'required|string|max:32']);
        $key='2fa:'.hash('sha256',$data['temp_token']);
        $pending=cache()->get($key);
        if (!$pending) throw ValidationException::withMessages(['temp_token'=>'Sesiune expirată. Autentifică-te din nou.']);
        $response=DB::transaction(function () use ($request,$key,$pending,$data) {
            $user=User::lockForUpdate()->find($pending['id']);
            if (!$user || !cache()->has($key) || !$user->two_factor_enabled || !$user->twoFactorSecret?->enabled || !$user->emailVerificationSatisfied() || $user->isLocked() || !hash_equals($pending['binding'],$this->binding($user,$request))) return null;
            $limit='factor:'.$user->id;
            abort_if(RateLimiter::tooManyAttempts($limit,5),429,'Prea multe încercări.');
            if (!$user->twoFactorSecret->consume($data['code'])) {
                RateLimiter::hit($limit,300);
                $this->logAttempt($request,$user->email,'invalid_factor');
                return null;
            }
            $user->twoFactorSecret->save();
            cache()->forget($key);
            RateLimiter::clear($limit);
            return $this->completeLogin($user,$request,$pending['remember']);
        });
        if (!$response) throw ValidationException::withMessages(['code'=>'Cod invalid, expirat sau deja utilizat.']);
        return $response;
    }

    private function completeLogin(User $user,Request $request,bool $remember)
    {
        $user->last_login_at=now();
        $user->last_login_ip=$request->ip();
        $user->save();
        $this->logAttempt($request,$user->email);
        $token=$user->createToken('sleeve',['*'],$remember ? now()->addDays(30) : now()->addHours(8));
        return response()->json(['user'=>$this->getUserData($user),'token'=>$token->plainTextToken])->header('Cache-Control','no-store');
    }

    private function logAttempt(Request $request,string $email,?string $failure=null): void
    {
        LoginAttempt::create(['email'=>$email,'ip_address'=>$request->ip(),'user_agent'=>mb_substr((string)$request->userAgent(),0,255),'successful'=>$failure===null,'failure_reason'=>$failure,'attempted_at'=>now()]);
    }

    public function logout(Request $request)
    {
        $token=$request->user()->currentAccessToken();
        abort_unless($token instanceof PersonalAccessToken,401);
        $token->delete();
        return response()->json(['message'=>'Deconectat.']);
    }

    public function me(Request $request)
    {
        return response()->json(['user'=>$this->getUserData($request->user())])->header('Cache-Control','no-store');
    }

    private function getUserData(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'email_verified' => $user->email_verified,
            'two_factor_enabled' => $user->two_factor_enabled,
            'locale' => $user->locale,
            'timezone' => $user->timezone,
            'last_login_at' => $user->last_login_at?->toIso8601String(),
        ];
    }
}
