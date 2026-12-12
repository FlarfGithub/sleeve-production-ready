<?php
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\PasswordResetMail;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    public function sendResetLink(Request $request) {
        $email=Str::lower($request->validate(['email'=>'required|string|email|max:255'])['email']);
        RateLimiter::attempt('reset:'.hash('sha256',$email),3,function () use ($email) {
            DB::transaction(function () use ($email) {
                $user=User::where('email',$email)->lockForUpdate()->first();
                if (!$user) return;
                $token=Str::random(64);
                DB::table('password_reset_tokens')->updateOrInsert(['email'=>$email],['token'=>hash('sha256',$token),'created_at'=>now()]);
                Mail::to($email)->queue((new PasswordResetMail($email,$token))->afterCommit());
            });
        },3600);
        return response()->json(['message'=>'Dacă ai cont, vei primi instrucțiuni de resetare.']);
    }

    public function reset(Request $request) {
        $data=$request->validate(['email'=>'required|string|email|max:255','token'=>'required|string|size:64','password'=>PasswordRules::confirmed()]);
        DB::transaction(function () use ($data) {
            $email=Str::lower($data['email']);
            $user=User::where('email',$email)->lockForUpdate()->first();
            if (!$user || ! DB::table('password_reset_tokens')->where('email',$email)->where('token',hash('sha256',$data['token']))->where('created_at','>',now()->subMinutes(15))->delete()) {
                throw ValidationException::withMessages(['token'=>'Link invalid sau expirat. Solicită unul nou.']);
            }
            $this->updatePassword($user,$data['password']);
        });
        return response()->json(['message'=>'Parola a fost resetată. Te poți autentifica.']);
    }

    public function change(Request $request) {
        $data=$request->validate(['current_password'=>'required|string|max:255','password'=>PasswordRules::confirmed()]);
        DB::transaction(function () use ($request,$data) {
            $user=User::lockForUpdate()->findOrFail($request->user()->id);
            if (!Hash::check($data['current_password'],$user->password)) {
                throw ValidationException::withMessages(['current_password'=>'Parola curentă este incorectă.']);
            }
            if (Hash::check($data['password'],$user->password)) {
                throw ValidationException::withMessages(['password'=>'Alege o parolă diferită.']);
            }
            $this->updatePassword($user,$data['password'],$request->user()->currentAccessToken()->id);
        });
        return response()->json(['message'=>'Parola a fost schimbată.']);
    }

    private function updatePassword(User $user,string $password,?int $keep=null):void {
        $user->password=Hash::make($password);
        $user->password_changed_at=now();
        $user->remember_token=null;
        $user->save();
        $user->tokens()->when($keep,fn($tokens)=>$tokens->whereKeyNot($keep))->delete();
        $user->twoFactorSecret()->where('enabled',false)->delete();
        DB::table('password_reset_tokens')->where('email',$user->email)->delete();
    }
}
