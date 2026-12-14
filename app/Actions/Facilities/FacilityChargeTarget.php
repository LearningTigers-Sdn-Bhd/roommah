<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Actions\Folio\CreateFolio;
use App\Enums\Folio\FolioStatus;
use App\Enums\Folio\FolioType;
use App\Enums\Reservations\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Models\Facilities\Facility;
use App\Models\Folio\Folio;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Services\Folio\FolioRouter;

final class FacilityChargeTarget
{
    public function __construct(private readonly FolioRouter $router, private readonly CreateFolio $create) {}

    public function unit(Reservation $reservation, ?int $requested = null): ReservationUnit
    {
        $unit = $reservation->units()->where('property_id', $reservation->property_id)
            ->whereIn('status', [UnitStatus::Confirmed, UnitStatus::CheckedIn, UnitStatus::CheckedOut])
            ->when($requested !== null, fn ($query) => $query->whereKey($requested))->orderBy('id')->first();
        if ($unit === null) {
            throw ActionRefused::because(__('Choose a live room from this reservation.'), 'reservation_not_live');
        }

        return $unit;
    }

    public function forReservation(Reservation $reservation, ReservationUnit $unit, Facility $facility, ?int $folioId): Folio
    {
        if ($folioId === null) {
            $folio = $this->router->targetFor($unit, $facility->chargeItem->transactionCode)
                ?? Folio::query()->where('property_id', $reservation->property_id)->where('reservation_id', $reservation->id)
                    ->where('type', FolioType::Master)->where('status', '!=', FolioStatus::Voided)->first()
                ?? ($this->create)($reservation, null);
            $folioId = $folio->id;
        }
        $folio = Folio::query()->where('property_id', $reservation->property_id)->where('reservation_id', $reservation->id)
            ->lockForUpdate()->find($folioId);
        if ($folio === null || $folio->status !== FolioStatus::Open) {
            throw ActionRefused::because(__('Pick an open folio on this reservation.'), 'folio_not_of_owner');
        }
        if ($folio->reservation_unit_id !== null) {
            $this->unit($reservation, $folio->reservation_unit_id);
        }

        return $folio;
    }
}
