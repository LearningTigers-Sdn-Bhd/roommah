<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Reservations\UnitStatus;
use App\Models\Guests\Guest;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;

/**
 * Checks whether a guest is an occupant of a CheckedIn unit in their property.
 * A booker who is not an occupant of a checked-in unit is not considered in house.
 */
final class GuestInHouse
{
    public function isInHouse(Guest $guest): bool
    {
        return ReservationUnit::query()
            ->where('property_id', $guest->property_id)
            ->where('status', UnitStatus::CheckedIn->value)
            ->whereIn('id', UnitGuest::query()->select('reservation_unit_id')->where('guest_id', $guest->id))
            ->exists();
    }
}
