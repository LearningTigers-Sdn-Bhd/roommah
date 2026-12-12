<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Actions\Folio\RepointGuestFolios;
use App\Actions\Reservations\RepointGuestReservations;
use App\Models\Guests\Guest;
use App\Services\Guests\Contracts\GuestMergeRepoint;

final class ReservationGuestMergeRepoint implements GuestMergeRepoint
{
    public function __construct(
        private RepointGuestReservations $repointReservations,
        private RepointGuestFolios $repointFolios,
    ) {}

    /**
     * @return array{reservations_moved: int, unit_guests_moved: int, unit_guest_duplicates_removed: int, folios_moved: int}
     */
    public function repoint(Guest $survivor, Guest $merged): array
    {
        $reservations = ($this->repointReservations)($survivor, $merged);
        $folios = ($this->repointFolios)($survivor, $merged);

        return [
            'reservations_moved' => $reservations['reservations'],
            'unit_guests_moved' => $reservations['unit_guests'],
            'unit_guest_duplicates_removed' => $reservations['duplicates_removed'],
            'folios_moved' => $folios['folios'],
        ];
    }
}
