<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\BookingEngine\BookingHoldStatus;
use App\Models\BookingEngine\BookingHold;
use Illuminate\Support\Facades\DB;

/**
 * Free a guest's rooms at once, when they go back from checkout. Returns false when the hold is not Held, with no write.
 * A guest who still pays later follows the late payment rule.
 */
final class ReleaseBookingHold
{
    public function __construct(private AnnounceBookingHoldRooms $announce) {}

    public function __invoke(BookingHold $hold): bool
    {
        return DB::transaction(function () use ($hold): bool {
            $released = BookingHold::query()
                ->where('property_id', $hold->property_id)
                ->whereKey($hold->id)
                ->where('status', BookingHoldStatus::Held->value)
                ->update(['status' => BookingHoldStatus::Expired, 'updated_at' => now()]);

            if ($released === 0) {
                return false;
            }

            ($this->announce)($hold->refresh());

            return true;
        });
    }
}
