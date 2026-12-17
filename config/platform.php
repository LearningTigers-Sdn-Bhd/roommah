<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Require Two-Factor Authentication for Platform Admins
    |--------------------------------------------------------------------------
    |
    | Off by default: admins without two-factor only see a reminder. On: admin
    | actions, commissions, Horizon and support access need it (D-052).
    |
    */

    'require_admin_two_factor' => env('PLATFORM_REQUIRE_ADMIN_2FA', false),

    /*
    |--------------------------------------------------------------------------
    | Demo Admin
    |--------------------------------------------------------------------------
    |
    | Sign-in for the platform admin that DemoSeeder creates. The seeder
    | refuses to run in production.
    |
    */

    'demo_staff_password' => env('DEMO_STAFF_PASSWORD'),
    'demo_admin' => [
        'email' => env('DEMO_ADMIN_EMAIL'),
        'password' => env('DEMO_ADMIN_PASSWORD'),
    ],

];
