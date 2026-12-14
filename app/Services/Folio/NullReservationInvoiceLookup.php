<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Services\Folio\Contracts\ReservationInvoiceLookup;

/**
 * Default before the city ledger module binds its own answer.
 */
final class NullReservationInvoiceLookup implements ReservationInvoiceLookup
{
    public function hasLiveInvoice(int $propertyId, int $reservationId): bool
    {
        return false;
    }
}
