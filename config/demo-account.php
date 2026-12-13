<?php

return [
    'provision' => env('SLEEVE_DEMO_ENABLED', true),
    'jury_email' => env('SLEEVE_DEMO_EMAIL', 'demo@sleeve.test'),
    'jury_password' => env('SLEEVE_DEMO_PASSWORD'),

    // Local development only.
    'email' => env('TEST_EMAIL', 'test@sleeve.local'),
    'password' => env('TEST_PASSWORD', env('APP_ENV') === 'local' ? 'SleeveDev2026!Max' : null),
];
