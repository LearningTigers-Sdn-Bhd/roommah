<?php

declare(strict_types=1);

namespace App\Actions\Registration;

use App\Enums\Registration\RegistrationCardStatus;
use App\Models\Registration\RegistrationCard;
use App\Models\Reservations\UnitGuest;
use App\Services\Registration\PropertyRegistrationCardRequirement;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class PrepareRegistrationCard
{
    public function __construct(
        private PropertyRegistrationCardRequirement $requirement,
    ) {}

    /**
     * Find the active (Draft or Signed) card for a unit guest, or create a new Draft.
     * Returns null when the unit or guest is ineligible.
     */
    public function __invoke(UnitGuest $unitGuest): ?RegistrationCard
    {
        if (! $this->requirement->canHaveCard($unitGuest)) {
            return null;
        }

        $propertyId = $unitGuest->reservationUnit()->firstOrFail()->property_id;

        $findOpen = static fn (): ?RegistrationCard => RegistrationCard::query()
            ->where('property_id', $propertyId)
            ->where('unit_guest_id', $unitGuest->id)
            ->where('status', '<>', RegistrationCardStatus::Void->value)
            ->first();

        try {
            return $findOpen() ?? DB::transaction(static function () use ($propertyId, $unitGuest): RegistrationCard {
                $card = new RegistrationCard;
                $card->forceFill([
                    'property_id' => $propertyId,
                    'unit_guest_id' => $unitGuest->id,
                    'status' => RegistrationCardStatus::Draft,
                ]);
                $card->save();

                return $card;
            });
        } catch (UniqueConstraintViolationException) {
            return $findOpen();
        }
    }
}
