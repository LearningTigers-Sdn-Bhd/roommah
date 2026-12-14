<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The arrivals, departures and day use the bookings on hand bring on each date: the units that hold inventory, one for
 * each room or bed. A day use arrives and departs on its date too, as the night audit counts check-ins and check-outs.
 */
final class BookedMovementCounts
{
    /**
     * @return array{arrivals: array<string, int>, departures: array<string, int>, day_use: array<string, int>}
     */
    public function between(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [
            'arrivals' => $this->countBy('arrival_date', $this->units($property), $from, $to),
            'departures' => $this->countBy('departure_date', $this->units($property), $from, $to),
            'day_use' => $this->countBy('arrival_date', $this->units($property)->where('stay_type', StayType::DayUse->value), $from, $to),
        ];
    }

    /**
     * @return Builder<ReservationUnit>
     */
    private function units(Property $property): Builder
    {
        return ReservationUnit::query()
            ->where('property_id', $property->id)
            ->whereIn('status', array_map(static fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()));
    }

    /**
     * @param  'arrival_date'|'departure_date'  $column
     * @param  Builder<ReservationUnit>  $units
     * @return array<string, int>
     */
    private function countBy(string $column, Builder $units, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $units
            ->whereBetween($column, [$from->toDateString(), $to->toDateString()])
            ->groupBy($column)
            ->selectRaw("{$column} as date, COUNT(*) as total")
            ->toBase()
            ->get()
            ->mapWithKeys(static fn (object $row): array => [(string) $row->date => (int) $row->total])
            ->all();
    }
}
