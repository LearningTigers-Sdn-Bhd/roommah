<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use App\Models\BookingEngine\BookingHold;

/**
 * The guest's Manage booking page on the microsite. It uses the hold's long random token, so a booking needs no second
 * token.
 */
final class BookingManageLink
{
    public function url(BookingHold $hold): string
    {
        $base = rtrim((string) config('booking.site_url'), '/');

        return $base.'/'.$hold->property->slug.'/manage/'.$hold->token;
    }
}
