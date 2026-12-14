<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Folio\FolioType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Folio\Folio;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;

/**
 * Checks whether a folio can be closed: no applicable in-house units and no incoming scheduled charges.
 */
final class FolioCloseGuard
{
    public function __construct(private ScheduledFolioRows $scheduledFolioRows) {}

    public function hasApplicableInHouseUnits(Folio $folio): bool
    {
        if ($folio->type === FolioType::ThirdParty || $folio->type === FolioType::Event) {
            return false;
        }

        if ($folio->type === FolioType::Unit) {
            return $folio->reservation_unit_id !== null
                && ReservationUnit::query()
                    ->where('property_id', $folio->property_id)
                    ->whereKey($folio->reservation_unit_id)
                    ->where('status', UnitStatus::CheckedIn->value)
                    ->exists();
        }

        return ReservationUnit::query()
            ->where('property_id', $folio->property_id)
            ->where('reservation_id', $folio->reservation_id)
            ->where('status', UnitStatus::CheckedIn->value)
            ->exists();
    }

    public function receivesIncomingScheduledCharges(Property $property, Reservation $reservation, Folio $folio): bool
    {
        $projection = $this->scheduledFolioRows->forReservation($property, $reservation);

        if ($projection->incomplete) {
            return true;
        }

        foreach ($projection->blocks as $block) {
            if ($block['target'] === $folio->id) {
                return true;
            }

            if ($block['target'] === null && $folio->type === FolioType::Unit && $block['unit'] === $folio->reservation_unit_id) {
                return true;
            }
        }

        return false;
    }
}
