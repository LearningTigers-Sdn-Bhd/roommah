<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Contracts;

use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;

/**
 * Extension point for Phase 12 Registration Cards.
 * Returns whether registration-card enforcement is active and how many required cards are missing.
 */
interface RegistrationCardRequirement
{
    public function isRequiredForCheckIn(Property $property): bool;

    public function missingCount(ReservationUnit $unit, Property $property): int;
}
