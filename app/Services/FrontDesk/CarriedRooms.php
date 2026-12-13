<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Enums\Rooms\SellUnit;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\RoomType;
use App\Services\Availability\FreeUnits;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Determines whether each added run of nights can carry the neighboring night's room or bed.
 */
final class CarriedRooms
{
    public function __construct(private FreeUnits $freeUnits) {}

    /**
     * @param  Collection<int, UnitNight>  $previous
     * @param  list<non-empty-list<CarbonImmutable>>  $runs
     * @return list<array{dates: non-empty-list<CarbonImmutable>, carried: int|null, free: bool}>
     */
    public function forRuns(
        ReservationUnit $unit,
        RoomType $roomType,
        Collection $previous,
        array $runs,
        CarbonImmutable $newArrival,
        CarbonImmutable $newDeparture,
    ): array {
        $isBed = $roomType->sell_unit === SellUnit::Bed;
        $result = [];

        foreach ($runs as $run) {
            $first = $run[0];
            $last = $run[array_key_last($run)];
            $neighbour = $this->nearestNight($previous, $first, $last);
            $carried = $neighbour === null ? null : ($isBed ? $neighbour->bed_id : $neighbour->room_id);

            $free = $carried !== null
                && $this->freeUnits->isSellable($roomType, $carried)
                && $this->freeUnits->firstTakenNight(
                    $roomType,
                    $carried,
                    $first,
                    $last->addDay(),
                    $unit->id,
                    $first->equalTo($newArrival) ? $unit->arrival_time : null,
                    $last->addDay()->equalTo($newDeparture) ? $unit->departure_time : null,
                ) === null;

            $result[] = [
                'dates' => $run,
                'carried' => $carried,
                'free' => $free,
            ];
        }

        return $result;
    }

    /**
     * @param  Collection<int, UnitNight>  $previous
     */
    private function nearestNight(Collection $previous, CarbonImmutable $first, CarbonImmutable $last): ?UnitNight
    {
        if ($previous->isEmpty()) {
            return null;
        }

        $before = $previous->filter(static fn (UnitNight $n): bool => $n->date->toImmutable()->lt($first))->last();

        if ($before instanceof UnitNight) {
            return $before;
        }

        $after = $previous->first(static fn (UnitNight $n): bool => $n->date->toImmutable()->gt($last));

        return $after instanceof UnitNight ? $after : $previous->first();
    }
}
