<?php

declare(strict_types=1);

namespace App\Services\Portal;

use App\Enums\Portal\PortalCancelMode;
use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\UnitStatus;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Services\BusinessDates\PropertyBusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * When a company user may edit guests, cancel free, or only ask to cancel. Read from the units and the
 * property's business date. `reservation->units` must be loaded.
 */
final class PortalBookingRules
{
    public function __construct(private PropertyBusinessDate $businessDate) {}

    public function today(Property $property): CarbonImmutable
    {
        return $this->businessDate->date($property);
    }

    public function arrival(Reservation $reservation): ?CarbonImmutable
    {
        $arrival = $this->confirmed($reservation)->min(static fn ($unit): string => $unit->arrival_date->toDateString());

        return $arrival === null ? null : CarbonImmutable::parse($arrival);
    }

    public function freeUntil(Reservation $reservation, Company $company): ?CarbonImmutable
    {
        $arrival = $this->arrival($reservation);

        if ($arrival === null || $company->portal_cancel_cutoff_days === null) {
            return null;
        }

        return $arrival->subDays($company->portal_cancel_cutoff_days);
    }

    public function cancelMode(Reservation $reservation, Company $company, CarbonImmutable $businessDate): PortalCancelMode
    {
        if (! $this->isOpen($reservation)) {
            return PortalCancelMode::Closed;
        }

        $freeUntil = $this->freeUntil($reservation, $company);

        return $freeUntil !== null && $businessDate->lte($freeUntil)
            ? PortalCancelMode::Free
            : PortalCancelMode::Request;
    }

    public function canEditGuests(Reservation $reservation, CarbonImmutable $businessDate): bool
    {
        $arrival = $this->arrival($reservation);

        return $this->isOpen($reservation) && $arrival !== null && $businessDate->lte($arrival);
    }

    private function isOpen(Reservation $reservation): bool
    {
        return $reservation->status === ReservationStatus::Confirmed
            && $this->confirmed($reservation)->isNotEmpty()
            && ! $reservation->units->contains(static fn ($unit): bool => in_array($unit->status, [UnitStatus::CheckedIn, UnitStatus::CheckedOut], true));
    }

    /**
     * @return Collection<int, mixed>
     */
    private function confirmed(Reservation $reservation): Collection
    {
        return $reservation->units->filter(static fn ($unit): bool => $unit->status === UnitStatus::Confirmed);
    }
}
