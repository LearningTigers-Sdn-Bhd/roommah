<?php

declare(strict_types=1);

use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Laravel\Sanctum\Http\Middleware\AuthenticateSession;
use Laravel\Sanctum\Sanctum;

return [
    /*
    | No stateful domains: the booking engine API takes bearer tokens only. A staff session never stands in for a token.
    */
    'stateful' => [],

    /*
    | An empty guard list keeps Sanctum on the bearer token alone. A `web` guard here would let a staff session pass an
    | API route.
    */
    'guard' => [],

    /*
    | Booking client tokens specify their own expiry when issued. No global expiration overrides it.
    */
    'expiration' => null,

    'token_prefix' => env('SANCTUM_TOKEN_PREFIX', 'rm_'),

    'middleware' => [
        'authenticate_session' => AuthenticateSession::class,
        'encrypt_cookies' => EncryptCookies::class,
        'validate_csrf_token' => ValidateCsrfToken::class,
    ],
];
