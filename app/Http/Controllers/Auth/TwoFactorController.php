<?php
namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\TwoFactorSecret;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorController extends Controller
{
    private function lockedUser(Request $request, bool $requirePassword=true): User {
        $user=User::lockForUpdate()->findOrFail($request->user()->id);
        abort_unless($user->tokens()->whereKey($request->user()->currentAccessToken()->id)->exists(),401);
        if ($requirePassword) {
            $password=$request->validate(['password'=>'required|string|max:255'])['password'];
            if (!Hash::check($password,$user->password)) {
                throw ValidationException::withMessages(['password'=>'Parola este incorectă.']);
            }
        }
        return $user;
    }

    public function enable(Request $request, Google2FA $totp) {
        return DB::transaction(function () use ($request,$totp) {
            $user=$this->lockedUser($request);
            abort_if($user->two_factor_enabled,409,'2FA este deja activă.');
            $secret=$totp->generateSecretKey();
            $factor=new TwoFactorSecret();
            $factor->encrypted_secret=Crypt::encryptString($secret);
            $factor->setup_token_id=$request->user()->currentAccessToken()->id;
            $user->twoFactorSecret()->delete();
            $user->twoFactorSecret()->save($factor);
            return response()->json(['secret'=>$secret,'qr_code_url'=>$totp->getQRCodeUrl(config('app.name'),$user->email,$secret)])->header('Cache-Control','no-store');
        });
    }

    public function confirm(Request $request) {
        $code=$request->validate(['code'=>'required|string|digits:6'])['code'];
        return DB::transaction(function () use ($request,$code) {
            $user=$this->lockedUser($request,false);
            $current=$request->user()->currentAccessToken()->id;
            $factor=$user->twoFactorSecret()->where('setup_token_id',$current)->where('enabled',false)->where('created_at','>',now()->subMinutes(10))->first();
            if (!$factor || !$factor->consume($code)) {
                throw ValidationException::withMessages(['code'=>'Cod incorect sau configurare expirată.']);
            }
            $factor->setup_token_id=null;
            $factor->enabled=true;
            $factor->enabled_at=now();
            $user->two_factor_enabled=true;
            $user->save();
            $user->tokens()->whereKeyNot($current)->delete();
            return $this->issueCodes($factor);
        });
    }

    public function disable(Request $request) {
        return $this->manage($request,true);
    }

    public function regenerateRecoveryCodes(Request $request) {
        return $this->manage($request,false);
    }

    private function manage(Request $request,bool $disable) {
        $code=$request->validate(['code'=>'required|string|max:32'])['code'];
        return DB::transaction(function () use ($request,$code,$disable) {
            $user=$this->lockedUser($request);
            $factor=$user->twoFactorSecret;
            if (!$factor?->enabled || !$factor->consume($code)) {
                throw ValidationException::withMessages(['code'=>'Cod invalid sau deja utilizat.']);
            }
            if (!$disable) return $this->issueCodes($factor);
            $factor->delete();
            $user->two_factor_enabled=false;
            $user->save();
            $user->tokens()->whereKeyNot($request->user()->currentAccessToken()->id)->delete();
            return response()->json(['message'=>'2FA a fost dezactivată.']);
        });
    }

    private function issueCodes(TwoFactorSecret $factor) {
        $codes=$factor->replaceRecoveryCodes();
        $factor->save();
        return response()->json(['recovery_codes'=>$codes])->header('Cache-Control','no-store');
    }
}
