<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\BookingEngine\BookingHoldStatus;
use App\Models\BookingEngine\BookingHold;

/**
 * Empty the guest details of holds that have been Expired or Confirmed for 30 days. A Paid hold keeps them, because its
 * booking is not made yet. Returns how many changed. Running it again finds nothing more.
 */
final class PurgeBookingHoldGuestDetails
{
    public function __invoke(): int
    {
        return BookingHold::query()
            ->whereIn('status', [BookingHoldStatus::Expired->value, BookingHoldStatus::Confirmed->value])
            ->where('updated_at', '<=', now()->subDays(BookingHold::PURGE_AFTER_DAYS))
            ->whereNotNull('guest_email')
            ->update([
                'guest_name' => null,
                'guest_email' => null,
                'guest_phone' => null,
                'guest_nationality' => null,
                'special_requests' => null,
                'guest_ip_hash' => null,
            ]);
    }
}
