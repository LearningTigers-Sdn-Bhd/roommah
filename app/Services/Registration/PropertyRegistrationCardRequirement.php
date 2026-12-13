<?php

declare(strict_types=1);

namespace App\Services\Registration;

use App\Enums\Registration\RegistrationCardScope;
use App\Enums\Registration\RegistrationCardStatus;
use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Registration\RegistrationCard;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Services\FrontDesk\Contracts\RegistrationCardRequirement;
use Illuminate\Support\Collection;

/**
 * Evaluates registration card eligibility and check-in requirements for a property.
 */
final class PropertyRegistrationCardRequirement implements RegistrationCardRequirement
{
    private const int ADULT_AGE = 18;

    public function isRequiredForCheckIn(Property $property): bool
    {
        $property->loadMissing('settings');

        return (bool) ($property->settings->card_required_for_check_in ?? false);
    }

    public function missingCount(ReservationUnit $unit, Property $property): int
    {
        return $this->missingFor($unit, $property)->count();
    }

    /**
     * @return Collection<int, UnitGuest>
     */
    public function missingFor(ReservationUnit $unit, Property $property): Collection
    {
        $signed = $this->signedUnitGuestIds($unit);

        return $this->requiredFor($unit, $property)
            ->reject(static fn (UnitGuest $unitGuest): bool => in_array($unitGuest->id, $signed, true))
            ->values();
    }

    /**
     * @return Collection<int, UnitGuest>
     */
    public function requiredFor(ReservationUnit $unit, Property $property): Collection
    {
        $property->loadMissing('settings');

        $guests = $unit->guests()
            ->with('guest')
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->get();

        $scope = $property->settings->registration_card_scope ?? RegistrationCardScope::PrimaryOnly;

        if ($scope === RegistrationCardScope::PrimaryOnly) {
            return $guests->filter(static fn (UnitGuest $unitGuest): bool => $unitGuest->is_primary)->values();
        }

        return $guests->filter(fn (UnitGuest $unitGuest): bool => ! $this->isMinor($unitGuest, $unit))->values();
    }

    public function canHaveCard(UnitGuest $unitGuest): bool
    {
        $unit = $unitGuest->reservationUnit()->firstOrFail();
        $guest = $unitGuest->guest()->firstOrFail();

        return in_array($unit->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)
            && $guest->merged_into_id === null
            && $guest->anonymized_at === null;
    }

    private function isMinor(UnitGuest $unitGuest, ReservationUnit $unit): bool
    {
        $birth = $unitGuest->guest->date_of_birth;

        if ($birth === null) {
            return false;
        }

        return $birth->diffInYears($unit->arrival_date, false) < self::ADULT_AGE;
    }

    /**
     * @return list<int>
     */
    private function signedUnitGuestIds(ReservationUnit $unit): array
    {
        return array_values(array_map(
            intval(...),
            RegistrationCard::query()
                ->where('property_id', $unit->property_id)
                ->where('status', RegistrationCardStatus::Signed->value)
                ->whereIn('unit_guest_id', $unit->guests()->select('id'))
                ->pluck('unit_guest_id')
                ->all(),
        ));
    }
}
