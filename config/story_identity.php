<?php

return [
    // Store only a password hash in the deployment environment.
    // Generate it with: php artisan tinker, then Hash::make('your-long-secret-code').
    'code_hash' => env('NAWARA_STORY_IDENTITY_CODE_HASH', ''),
];
