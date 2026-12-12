<?php

return [
    'hcaptcha' => [
        'site_key' => env('HCAPTCHA_SITE_KEY'),
        'secret' => env('HCAPTCHA_SECRET'),
        'verify_url' => 'https://hcaptcha.com/siteverify',
        'timeout' => 5,
    ],
    'recaptcha' => [
        'secret_key' => env('RECAPTCHA_SECRET'),
        'site_key' => env('RECAPTCHA_SITE_KEY'),
    ],
];
