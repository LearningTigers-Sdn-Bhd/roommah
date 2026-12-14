<?php

declare(strict_types=1);

return [
    /*
    | Where the guest's Manage booking and confirmation pages live. The microsite is a separate deployment; the API only
    | mode uses the return address each payment named instead.
    */
    'site_url' => env('BOOKING_SITE_URL', env('APP_URL', 'http://localhost')),
];
