<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\BookingEngine\BookingHoldStatus;
use App\Models\BookingEngine\BookingHold;

/**
 * Mark Held holds past their expiry as Expired, and tell the channels. This is tidying: availability already ignores
 * them. Returns how many changed. Running it again finds nothing more.
 */
final class ExpireBookingHolds
{
    public function __construct(private ReleaseBookingHold $release) {}

    public function __invoke(): int
    {
        $expired = 0;

        BookingHold::query()
            ->where('status', BookingHoldStatus::Held->value)
            ->where('expires_at', '<=', now())
            ->chunkById(100, function ($holds) use (&$expired): void {
                foreach ($holds as $hold) {
                    if (($this->release)($hold)) {
                        $expired++;
                    }
                }
            });

        return $expired;
    }
}
