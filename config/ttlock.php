<?php

declare(strict_types=1);

return [
    'base_url' => env('TTLOCK_BASE_URL', 'https://euapi.ttlock.com'),
    'client_id' => env('TTLOCK_CLIENT_ID'),
    'client_secret' => env('TTLOCK_CLIENT_SECRET'),
    'queue_connection' => env('TTLOCK_QUEUE_CONNECTION', env('APP_ENV', 'production') === 'production' ? 'redis' : 'door-locks'),
];
