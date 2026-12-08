<?php

declare(strict_types=1);

date_default_timezone_set(getenv('APP_TIMEZONE') ?: 'UTC');

return [
    'env' => getenv('APP_ENV') ?: 'local',
    'url' => rtrim(getenv('APP_URL') ?: 'http://localhost/DailyMicroChallenge/public', '/'),
    'timezone' => 'UTC',
    'session_name' => 'daily_arena_session',
    'max_answer_bytes' => 5000,
];
