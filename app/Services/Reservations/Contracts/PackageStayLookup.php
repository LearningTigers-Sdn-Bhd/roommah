<?php

declare(strict_types=1);

namespace App\Services\Reservations\Contracts;

use App\Models\Property\Property;
use App\Models\Reservations\Reservation;

interface PackageStayLookup
{
    public function isStay(Property $property, Reservation $reservation): bool;
}
