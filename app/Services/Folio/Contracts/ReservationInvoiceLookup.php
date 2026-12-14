<?php

declare(strict_types=1);

namespace App\Services\Folio\Contracts;

/**
 * Contract owned by Folio so reservation code can ask whether an issued city ledger invoice exists for a
 * booking without depending on the higher city ledger module.
 */
interface ReservationInvoiceLookup
{
    public function hasLiveInvoice(int $propertyId, int $reservationId): bool;
}
