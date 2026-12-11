<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Require Two-Factor Authentication for Platform Admins
    |--------------------------------------------------------------------------
    |
    | On by default. Only the local environment may disable this setting;
    | outside local, platform admins must confirm two-factor authentication
    | before performing admin write actions.
    |
    */

    'require_admin_two_factor' => env('PLATFORM_REQUIRE_ADMIN_2FA', true),

];
