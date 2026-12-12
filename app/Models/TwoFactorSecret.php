<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TwoFactorSecret extends Model
{
    protected $hidden = ['encrypted_secret','recovery_codes','setup_token_id'];

    protected $fillable = [
        'user_id',
        'encrypted_secret',
        'recovery_codes',
        'enabled',
        'enabled_at',
    ];

    protected $casts = [
        'recovery_codes' => 'array',
        'enabled' => 'boolean',
        'enabled_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Call inside a transaction with the parent user locked. Save the consumed
    // step or recovery digest in the same transaction as the authorized action.
    public function consume(string $code):bool {
        if (preg_match('/^[0-9]{6}$/D',$code)) {
            $step=app(\PragmaRX\Google2FA\Google2FA::class)->verifyKeyNewer(
                \Illuminate\Support\Facades\Crypt::decryptString($this->encrypted_secret),$code,(int)$this->last_used_step,1,intdiv(now()->timestamp,30));
            if (!$step) return false;
            $this->last_used_step=$step;
            return true;
        }
        $codes=$this->recovery_codes;
        if (!$this->enabled || !is_array($codes)) return false;
        $index=array_search(hash('sha256',strtoupper($code)),$codes,true);
        if ($index===false) return false;
        unset($codes[$index]);
        $this->recovery_codes=array_values($codes);
        return true;
    }

    public function replaceRecoveryCodes():array {
        $codes=[];
        for($i=0;$i<10;$i++) {
            $codes[]=strtoupper(implode('-',str_split(bin2hex(random_bytes(12)),6)));
        }
        $this->recovery_codes=array_map(fn($code)=>hash('sha256',$code),$codes);
        return $codes;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }
}
