<?php

declare(strict_types=1);

namespace App\Services\DoorLocks;

use App\Data\DoorLocks\StayPasscodeTarget;
use App\Enums\Property\PropertyStatus;
use App\Enums\Reservations\UnitStatus;
use App\Features\DoorLocks;
use App\Models\DoorLocks\DoorLock;
use App\Models\DoorLocks\DoorLockConnection;
use App\Models\Reservations\ReservationUnit;
use App\Services\BusinessDates\PropertyToday;
use Carbon\CarbonImmutable;
use Laravel\Pennant\Feature;

final class DesiredStayPasscode
{
    public function __construct(private PropertyToday $today, private OccupiedStayRoom $room) {}

    public function for(ReservationUnit $unit, DoorLockConnection $connection): ?StayPasscodeTarget
    {
        if ($connection->property_id !== $unit->property_id || ! $connection->enabled
            || $unit->status !== UnitStatus::CheckedIn || $unit->checked_in_at === null) {
            return null;
        }

        $property = $unit->loadMissing('property')->property;
        if ($property->status !== PropertyStatus::Live || ! Feature::for($property)->active(DoorLocks::class)) {
            return null;
        }

        $now = $this->today->now($property);
        $end = CarbonImmutable::parse($unit->departure_date->toDateString().' '.$unit->departure_time, $now->timezone)->startOfMinute()->utc();
        $start = $unit->checked_in_at->startOfMinute();
        if ($end->lte($now) || $end->lte($start)) {
            return null;
        }

        $roomId = $this->room->id($unit, $now);
        $lock = $roomId === null ? null : DoorLock::query()->where('property_id', $unit->property_id)
            ->where('room_id', $roomId)->where('available', true)->where('has_gateway', true)->first();

        return $lock === null ? null : new StayPasscodeTarget($lock, $unit->checked_in_at, $start, $end);
    }
}
