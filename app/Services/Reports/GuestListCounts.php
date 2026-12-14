<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Services\Reservations\UnitRules;

/**
 * The tab counts of the Guest list page, one COUNT query per tab, on the same query each report lists. The rows of the
 * open tab are built by that report; a count is not.
 */
final class GuestListCounts
{
    public function __construct(private UnitRules $unitRules) {}

    /**
     * @return array{arrivals: int, in_house: int, departures: int, checked_out: int}
     */
    public function forRange(Property $property, string $from, string $to): array
    {
        return [
            'arrivals' => $this->unitRules->arriving($property, $from, $to)->count(),
            'in_house' => $this->unitRules->staying($property, $from, $from)->count(),
            'departures' => $this->unitRules->departing($property, $from, $to)->count(),
            'checked_out' => ReservationUnit::query()
                ->where('reservation_units.property_id', $property->id)
                ->whereBetween('reservation_units.departure_date', [$from, $to])
                ->where('reservation_units.status', UnitStatus::CheckedOut->value)
                ->count(),
        ];
    }
}
