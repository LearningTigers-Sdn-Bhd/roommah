<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Models\Property\Property;
use App\Services\Folio\Contracts\BillableReservation;
use App\Services\Folio\Contracts\StayLedgerRepository;
use Carbon\CarbonImmutable;

/**
 * Validates allowed service dates for manual folio postings: from the later of
 * (earliest reservation arrival or creation date) and the property's first business date,
 * up to the current open business date.
 */
final class ServiceDateRange
{
    public function __construct(
        private StayLedgerRepository $stays,
    ) {}

    public function earliest(Property $property, BillableReservation $reservation): ?CarbonImmutable
    {
        $first = $property->businessDates()->min('date');

        if (! is_string($first)) {
            return null;
        }

        $createdAt = $reservation->reservationCreatedAt();
        $created = $createdAt !== null ? CarbonImmutable::parse($createdAt->toDateString()) : CarbonImmutable::parse($first);
        $arrival = $this->stays->earliestArrivalDate($reservation->reservationId());
        $start = $arrival !== null && $arrival->lessThan($created) ? $arrival : $created;
        $opened = CarbonImmutable::parse($first);

        return $start->greaterThan($opened) ? $start : $opened;
    }

    public function allows(Property $property, BillableReservation $reservation, CarbonImmutable $businessDate, string $date): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return false;
        }

        $parsed = CarbonImmutable::createFromFormat('Y-m-d', $date);

        if ($parsed === null || $parsed->toDateString() !== $date) {
            return false;
        }

        $earliest = $this->earliest($property, $reservation);

        return $earliest !== null && $date >= $earliest->toDateString() && $date <= $businessDate->toDateString();
    }
}
