<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\StayView;

use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Services\Reservations\ReservationFolioProjection;

/**
 * Read-only folio peek for Stay View: delegates to the audited ReservationFolioProjection
 * so peek totals always match the reservation overview and folio tab.
 */
final class StayFolioPeek
{
    public function __construct(private ReservationFolioProjection $projection) {}

    /**
     * @return array<string, mixed>
     */
    public function for(Property $property, Reservation $reservation): array
    {
        return $this->projection->forReservation($property, $reservation)['money'];
    }
}
