<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Models\Catalogues\Tax;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\FrontDesk\Contracts\CompanyCreditCheck;
use App\Services\FrontDesk\Contracts\RegistrationCardRequirement;
use App\Services\Reservations\UnitNationality;

/**
 * Evaluates check-in prerequisites (registration card, foreign-guest nationality, company credit).
 */
final class CheckInGuards
{
    public function __construct(
        private UnitNationality $unitNationality,
        private RegistrationCardRequirement $registrationCards,
        private CompanyCreditCheck $creditCheck,
    ) {}

    public function cardRequired(Property $property): bool
    {
        return $this->registrationCards->isRequiredForCheckIn($property);
    }

    public function missingCards(ReservationUnit $unit, Property $property): int
    {
        return $this->cardRequired($property)
            ? $this->registrationCards->missingCount($unit, $property)
            : 0;
    }

    public function hasForeignTax(int $propertyId): bool
    {
        return Tax::query()
            ->where('property_id', $propertyId)
            ->where('enabled', true)
            ->where('foreign_guests_only', true)
            ->exists();
    }

    public function needsNationality(ReservationUnit $unit): bool
    {
        return $this->unitNationality->for($unit) === null && $this->hasForeignTax($unit->property_id);
    }

    public function creditExceeded(?Company $company): bool
    {
        return $company !== null && $this->creditCheck->isEnforced() && ! $this->creditCheck->isAllowed($company);
    }

    public function recordCreditOverride(?User $actor, Company $company, string $reason, string $action): void
    {
        $this->creditCheck->recordOverride($actor, $company, $reason, $action);
    }
}
