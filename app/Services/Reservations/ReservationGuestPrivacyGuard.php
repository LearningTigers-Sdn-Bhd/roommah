<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Models\Guests\Guest;
use App\Services\Folio\FolioBalance;
use App\Services\Guests\Contracts\GuestPrivacyGuard;

final class ReservationGuestPrivacyGuard implements GuestPrivacyGuard
{
    public function __construct(
        private GuestInHouse $guestInHouse,
        private FolioBalance $folioBalance,
    ) {}

    public function isInHouse(Guest $guest): bool
    {
        return $this->guestInHouse->isInHouse($guest);
    }

    public function hasOpenBalance(Guest $guest): bool
    {
        return $this->folioBalance->guestHasOpenBalance($guest);
    }
}
