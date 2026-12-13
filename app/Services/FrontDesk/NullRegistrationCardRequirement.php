<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Services\FrontDesk\Contracts\RegistrationCardRequirement;

/**
 * Default binding until Phase 12 Registration Cards ships.
 * Reports registration-card enforcement as unavailable (never manufactures signed cards).
 */
final class NullRegistrationCardRequirement implements RegistrationCardRequirement
{
    public function isRequiredForCheckIn(Property $property): bool
    {
        return false;
    }

    public function missingCount(ReservationUnit $unit, Property $property): int
    {
        return 0;
    }
}
