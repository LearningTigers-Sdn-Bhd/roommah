<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Services\Reservations\UnitRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;

/**
 * The reservation units that stayed in a date range, for the Non-national guests and Police reports: the Staying rule
 * of `UnitRules`, with the reservation, booker and occupants loaded. Checked in and Checked out only, so an expected or
 * missed arrival is not listed.
 */
final class StayUnits
{
    public function __construct(private UnitRules $unitRules) {}

    /**
     * @param  list<int>|null  $unitIds  Only these units, when given.
     * @return EloquentCollection<int, ReservationUnit>
     */
    public function between(Property $property, ReportFilters $filters, ?array $unitIds = null): EloquentCollection
    {
        return $this->unitRules->staying($property, $filters->from, $filters->to)
            ->when($unitIds !== null, static fn (Builder $query) => $query->whereIn('reservation_units.id', $unitIds))
            ->with(['reservation.booker', 'guests.guest', 'roomType', 'dayUse'])
            ->orderBy('reservation_units.id')
            ->get();
    }

    /**
     * The nights of the stay inside the range: the arrival night up to the night before departure. A day use has none.
     */
    public function nightsInRange(ReservationUnit $unit, ReportFilters $filters): int
    {
        $first = CarbonImmutable::parse($unit->arrival_date->toDateString())->max(CarbonImmutable::parse($filters->from));
        $end = CarbonImmutable::parse($unit->departure_date->toDateString())->min(CarbonImmutable::parse($filters->to)->addDay());

        return max(0, (int) $first->diffInDays($end));
    }
}
