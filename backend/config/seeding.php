<?php

return [
    'seed_password' => env('SEED_PASSWORD', 'StudyBuddySeed123!'),
    'admin_name' => env('ADMIN_NAME', 'Study Buddy Admin'),
    'admin_email' => env('ADMIN_EMAIL', 'admin@studybuddy.test'),
    'admin_password' => env('ADMIN_PASSWORD') ?: env('SEED_PASSWORD', 'StudyBuddySeed123!'),
];
