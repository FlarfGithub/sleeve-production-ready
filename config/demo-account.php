<?php

return [
    'email' => env('TEST_EMAIL', 'test@sleeve.local'),
    'password' => env('TEST_PASSWORD', env('APP_ENV') === 'local' ? 'SleeveDev2026!Max' : null),
];
