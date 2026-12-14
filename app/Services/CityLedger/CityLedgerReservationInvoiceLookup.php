<?php

declare(strict_types=1);

namespace App\Services\CityLedger;

use App\Enums\CityLedger\ArInvoiceStatus;
use App\Enums\CityLedger\ArInvoiceType;
use App\Models\CityLedger\ArInvoice;
use App\Models\Folio\Folio;
use App\Services\Folio\Contracts\ReservationInvoiceLookup;

/**
 * Whether a booking has a city ledger invoice that is not void, which blocks changing its company.
 */
final class CityLedgerReservationInvoiceLookup implements ReservationInvoiceLookup
{
    public function hasLiveInvoice(int $propertyId, int $reservationId): bool
    {
        return ArInvoice::query()
            ->where('property_id', $propertyId)
            ->where('type', ArInvoiceType::Invoice->value)
            ->where('status', '<>', ArInvoiceStatus::Void->value)
            ->whereIn('folio_id', Folio::query()
                ->where('property_id', $propertyId)
                ->where('reservation_id', $reservationId)
                ->select('id'))
            ->exists();
    }
}
