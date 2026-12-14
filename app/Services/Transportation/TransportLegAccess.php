<?php

declare(strict_types=1);

namespace App\Services\Transportation;

use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Exceptions\ActionRefused;
use App\Features\Transportation;
use App\Models\Reservations\ReservationUnit;

/**
 * Whether a unit's leg may still change: mode on, stay open, and no boat legs on day use.
 */
final class TransportLegAccess
{
    /**
     * @throws ActionRefused
     */
    public function assertCanChange(ReservationUnit $unit, TransportMode $mode, TransportDirection $direction): void
    {
        if (! Transportation::allows($unit->property, $mode)) {
            throw ActionRefused::because(__(':mode is not on for this property.', ['mode' => $mode->featureLabel()]), 'mode_off', 404);
        }

        if ($mode === TransportMode::Boat && $unit->stay_type === StayType::DayUse) {
            throw ActionRefused::because(__('Day use bookings have no boat legs.'), 'day_use');
        }

        $open = $direction === TransportDirection::In
            ? $unit->status === UnitStatus::Confirmed
            : in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true);

        if (! $open) {
            throw ActionRefused::because(__('This stay is closed, so its transport legs cannot change.'), 'unit_not_open');
        }
    }
}
