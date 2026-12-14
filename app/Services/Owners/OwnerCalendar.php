<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Data\Owners\OwnerCalendarCellData;
use App\Data\Owners\OwnerCalendarRowData;
use App\Models\Owners\RoomOwnerContract;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriodImmutable;

/**
 * A month grid of the owner's own rooms: one row per room, one cell per day. Free means no booking is assigned to the
 * room that day. The owner cannot open a booking from the grid.
 */
final class OwnerCalendar
{
    public function __construct(private readonly OwnerNightFacts $facts) {}

    /**
     * @return list<OwnerCalendarRowData>
     */
    public function month(UnitOwnerScope $scope, CarbonImmutable $month): array
    {
        $first = $month->startOfMonth();
        $last = $month->endOfMonth()->startOfDay();
        $facts = $this->facts->forRange($scope, $first, $last);
        $days = array_map(static fn (CarbonImmutable $day): string => $day->toDateString(), iterator_to_array(CarbonPeriodImmutable::create($first, $last), false));
        $rooms = [];

        foreach ($scope->contracts() as $contract) {
            if ($this->touches($contract, $first, $last)) {
                $rooms[$contract->room_id] ??= $contract;
            }
        }

        uasort($rooms, static fn (RoomOwnerContract $a, RoomOwnerContract $b): int => strnatcmp($a->room->number, $b->room->number));

        return array_values(array_map(static fn (RoomOwnerContract $contract): OwnerCalendarRowData => new OwnerCalendarRowData(
            roomId: $contract->room_id,
            roomNumber: $contract->room->number,
            roomTypeName: $contract->room->roomType->name,
            cells: array_map(static fn (string $date): OwnerCalendarCellData => new OwnerCalendarCellData($date, $facts->state($contract->room_id, $date)), $days),
        ), $rooms));
    }

    private function touches(RoomOwnerContract $contract, CarbonImmutable $first, CarbonImmutable $last): bool
    {
        return $contract->starts_on->lessThanOrEqualTo($last) && ($contract->ends_on === null || $contract->ends_on->greaterThanOrEqualTo($first));
    }
}
