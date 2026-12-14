<?php

declare(strict_types=1);

namespace App\Services\DoorLocks;

use App\Enums\Reservations\StayType;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Room;
use Carbon\CarbonImmutable;

final class OccupiedStayRoom
{
    public function id(ReservationUnit $unit, CarbonImmutable $localNow): ?int
    {
        if ($unit->stay_type === StayType::DayUse) {
            $id = $unit->dayUse()->whereNull('released_at')->first(['room_id'])?->room_id;
        } else {
            $night = $unit->nights()->where('date', '<=', $localNow->toDateString())->orderByDesc('date')->with('bed')->first();
            $id = $night === null ? null : ($night->room_id ?? $night->bed?->room_id);
        }

        return $id !== null && Room::query()->where('property_id', $unit->property_id)->whereKey($id)->exists() ? $id : null;
    }
}
