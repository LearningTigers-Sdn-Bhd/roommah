<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Guest Identity Index Key
    |--------------------------------------------------------------------------
    |
    | Dedicated key for HMAC-SHA256 exact-match indexing of guest identity
    | document numbers. Kept separate from APP_KEY so rotating APP_KEY does
    | not break identity lookups. Generate with:
    |   php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"
    |
    */
    'index_key' => env('GUEST_INDEX_KEY'),
];
