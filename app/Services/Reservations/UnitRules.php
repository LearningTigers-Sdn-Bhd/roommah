<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use Illuminate\Database\Eloquent\Builder;

/**
 * Shared unit date/status rules for Arriving, Departing, Staying, and All views.
 */
final class UnitRules
{
    /**
     * @return Builder<ReservationUnit>
     */
    public function arriving(Property $property, ?string $from, ?string $to): Builder
    {
        return $this->onDates($this->holding($property), 'arrival_date', $from, $to);
    }

    /**
     * @return Builder<ReservationUnit>
     */
    public function departing(Property $property, ?string $from, ?string $to): Builder
    {
        return $this->onDates($this->holding($property), 'departure_date', $from, $to);
    }

    /**
     * @return Builder<ReservationUnit>
     */
    public function staying(Property $property, ?string $from, ?string $to): Builder
    {
        return $this->overlapping(
            ReservationUnit::query()
                ->where('reservation_units.property_id', $property->id)
                ->whereIn('reservation_units.status', [UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value]),
            $from,
            $to,
        );
    }

    /**
     * @return Builder<ReservationUnit>
     */
    public function all(Property $property, ?string $from, ?string $to): Builder
    {
        return $this->overlapping(
            ReservationUnit::query()->where('reservation_units.property_id', $property->id),
            $from,
            $to,
        );
    }

    /**
     * @return Builder<ReservationUnit>
     */
    private function holding(Property $property): Builder
    {
        return ReservationUnit::query()
            ->where('reservation_units.property_id', $property->id)
            ->whereIn('reservation_units.status', array_map(static fn (UnitStatus $s): string => $s->value, UnitStatus::holdingInventory()));
    }

    /**
     * @param  Builder<ReservationUnit>  $query
     * @return Builder<ReservationUnit>
     */
    private function onDates(Builder $query, string $column, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($from !== null, static fn (Builder $q) => $q->where('reservation_units.'.$column, '>=', $from))
            ->when($to !== null, static fn (Builder $q) => $q->where('reservation_units.'.$column, '<=', $to));
    }

    /**
     * @param  Builder<ReservationUnit>  $query
     * @return Builder<ReservationUnit>
     */
    private function overlapping(Builder $query, ?string $from, ?string $to): Builder
    {
        return $query
            ->when($to !== null, static fn (Builder $q) => $q->where('reservation_units.arrival_date', '<=', $to))
            ->when($from !== null, static fn (Builder $q) => $q->where(static fn (Builder $stay) => $stay
                ->where('reservation_units.departure_date', '>', $from)
                ->orWhere(static fn (Builder $dayUse) => $dayUse
                    ->where('reservation_units.stay_type', StayType::DayUse->value)
                    ->where('reservation_units.arrival_date', '>=', $from))));
    }
}
