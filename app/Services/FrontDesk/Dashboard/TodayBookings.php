<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Dashboard;

use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use Carbon\CarbonImmutable;

/**
 * Counts reservations and live units booked on the property's business date (respecting property timezone boundaries).
 */
final class TodayBookings
{
    /**
     * @return array{reservations: int, units: int}
     */
    public function forDate(Property $property, CarbonImmutable $businessDate): array
    {
        $property->loadMissing('settings');
        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');
        $dayStartUtc = $businessDate->setTimezone($timeZone)->startOfDay()->utc();
        $dayEndUtc = $businessDate->setTimezone($timeZone)->endOfDay()->utc();

        $liveStatuses = array_map(static fn (UnitStatus $s): string => $s->value, [
            UnitStatus::Confirmed,
            UnitStatus::CheckedIn,
            UnitStatus::CheckedOut,
        ]);

        $reservationCount = Reservation::query()
            ->where('property_id', $property->id)
            ->whereBetween('created_at', [$dayStartUtc, $dayEndUtc])
            ->whereHas('units', static fn ($q) => $q->whereIn('status', $liveStatuses))
            ->count();

        $unitCount = ReservationUnit::query()
            ->where('property_id', $property->id)
            ->whereIn('status', $liveStatuses)
            ->whereHas('reservation', static fn ($q) => $q->whereBetween('created_at', [$dayStartUtc, $dayEndUtc]))
            ->count();

        return [
            'reservations' => $reservationCount,
            'units' => $unitCount,
        ];
    }
}
