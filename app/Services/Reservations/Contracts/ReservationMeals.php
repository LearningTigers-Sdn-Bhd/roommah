<?php

declare(strict_types=1);

namespace App\Services\Reservations\Contracts;

use App\Models\Property\Property;
use App\Models\Reservations\Reservation;

interface ReservationMeals
{
    /** @return list<object> */
    public function forReservation(Property $property, Reservation $reservation, ?string $arrival, ?string $departure): array;
}
