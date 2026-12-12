<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Rooms\SellUnit;
use App\Models\Reservations\ReservationUnit;

/**
 * Maximum number of guests a reservation unit can hold: 1 for a bed unit, adults + children for a room unit.
 */
final class UnitCapacity
{
    public function of(ReservationUnit $unit): int
    {
        $unit->loadMissing('roomType');

        return $unit->roomType->sell_unit === SellUnit::Bed
            ? 1
            : max(1, $unit->adults + $unit->children);
    }
}
