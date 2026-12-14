<?php

declare(strict_types=1);

namespace App\Services\Facilities;

use App\Enums\Facilities\FacilityBookingStatus;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;

final class FacilityAvailability
{
    public function placesLeft(Facility $facility, string $date, string $starts, string $ends, ?int $except = null): int
    {
        $bookings = FacilityBooking::query()->where('property_id', $facility->property_id)->where('facility_id', $facility->id)
            ->where('booking_date', $date)->where('status', FacilityBookingStatus::Confirmed)
            ->where('starts_at', '<', $ends)->where('ends_at', '>', $starts)
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except))
            ->get(['starts_at', 'ends_at', 'quantity', 'private']);

        $points = [];
        foreach ($bookings as $booking) {
            if ($booking->private) {
                return 0;
            }
            $from = max($booking->starts_at, $starts);
            $to = min($booking->ends_at, $ends);
            $points[$from] = ($points[$from] ?? 0) + $booking->quantity;
            $points[$to] = ($points[$to] ?? 0) - $booking->quantity;
        }
        ksort($points);
        $peak = $occupied = 0;
        foreach ($points as $delta) {
            $occupied += $delta;
            $peak = max($peak, $occupied);
        }

        return max(0, $facility->capacity - $peak);
    }
}
