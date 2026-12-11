<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Mailbox Master Switch
    |--------------------------------------------------------------------------
    |
    | Local environment only. Everywhere else /mailbox must not exist because
    | captured mail holds password reset links and sign-in codes.
    |
    */

    'enabled' => env('APP_ENV') === 'local',

    'decorate' => null,

    'path' => 'mailbox',

    'middleware' => ['web'],

    'gate' => 'viewMailbox',

    'unauthorized_redirect' => null,

    'store' => [
        'driver' => 'sqlite',
        'resolvers' => [],
        'file' => [
            'path' => storage_path('app/mailbox'),
        ],
        'database' => [
            'connection' => 'mailbox',
            'table' => 'mailbox_messages',
        ],
    ],

    'retention' => 60 * 60 * 24,

    'retention_schedule' => false,

    'per_page' => 20,

    'polling' => [
        'enabled' => true,
        'interval' => 5000,
    ],

    'attachments' => [
        'enabled' => true,
        'disk' => 'mailbox',
        'path' => 'attachments',
    ],

];
