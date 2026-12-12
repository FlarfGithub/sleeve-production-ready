<?php
namespace App\Http\Controllers\Auth;

use Illuminate\Validation\Rules\Password;

final class PasswordRules
{
    public static function confirmed(): array
    {
        return ['bail','required','string','confirmed', 'not_regex:/\x00/',
            // bcrypt's input limit is in bytes, not characters.
            function ($attribute, $value, $fail) {
                if (strlen($value) > 72) {
                    $fail('Parola poate avea cel mult 72 de octeți.');
                }
            },
            Password::min(12)->mixedCase()->numbers()->symbols()->uncompromised(),
        ];
    }
}
