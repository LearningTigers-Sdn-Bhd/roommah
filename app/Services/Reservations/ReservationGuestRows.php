<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Data\Reservations\ReservationGuestRowData;
use App\Data\Reservations\ReservationUnitDetailData;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\UnitGuest;
use Illuminate\Support\Collection;

/**
 * Batch-loads occupant rows for the reservation page in one query, redacting guest PII without guests.view.
 */
final class ReservationGuestRows
{
    /**
     * @param  list<ReservationUnitDetailData>  $units
     * @return list<ReservationGuestRowData>
     */
    public function rows(Reservation $reservation, array $units, bool $canViewGuests): array
    {
        $unitMap = collect($units)->keyBy('id');
        $unitIds = array_map(intval(...), array_keys($unitMap->all()));

        $occupants = $unitIds === []
            ? collect()
            : UnitGuest::query()
                ->whereIn('reservation_unit_id', $unitIds)
                ->with($canViewGuests ? ['guest:id,full_name,phone,email,nationality_code'] : [])
                ->orderBy('reservation_unit_id')
                ->orderByDesc('is_primary')
                ->orderBy('id')
                ->get()
                ->groupBy('reservation_unit_id');

        $booker = $reservation->booker;
        $bookerStays = $occupants->flatten()->contains(
            static fn (UnitGuest $ug): bool => $ug->guest_id === $reservation->booker_guest_id,
        );

        $rows = [];

        if (! $bookerStays && $booker !== null) {
            $rows[] = new ReservationGuestRowData(
                guestId: $canViewGuests ? $booker->id : null,
                name: $canViewGuests ? $booker->full_name : null,
                phone: $canViewGuests ? $booker->phone : null,
                email: $canViewGuests ? $booker->email : null,
                nationalityCode: $canViewGuests ? $booker->nationality_code : null,
                unitId: null,
                unitLabel: null,
                unitStatus: null,
                isPrimary: false,
                isBooker: true,
                roles: [__('Booker')],
            );
        }

        foreach ($unitMap as $unitId => $unit) {
            /** @var Collection<int, UnitGuest> $unitGuests */
            $unitGuests = $occupants->get($unitId, collect());
            $unitLabel = $unit->assignedLabel !== null
                ? $unit->roomTypeName.' · '.$unit->assignedLabel
                : $unit->roomTypeName;

            if ($unitGuests->isEmpty()) {
                $rows[] = new ReservationGuestRowData(
                    guestId: null,
                    name: null,
                    phone: null,
                    email: null,
                    nationalityCode: null,
                    unitId: (int) $unitId,
                    unitLabel: $unitLabel,
                    unitStatus: $unit->status,
                    isPrimary: false,
                    isBooker: false,
                    roles: [],
                );

                continue;
            }

            foreach ($unitGuests as $unitGuest) {
                $isBooker = $unitGuest->guest_id === $reservation->booker_guest_id;
                /** @var list<string> $roles */
                $roles = array_values(array_filter([
                    $isBooker ? (string) __('Booker') : null,
                    $unitGuest->is_primary ? (string) __('Primary') : null,
                ]));

                $rows[] = new ReservationGuestRowData(
                    guestId: $canViewGuests ? $unitGuest->guest_id : null,
                    name: $canViewGuests ? $unitGuest->guest->full_name : null,
                    phone: $canViewGuests ? $unitGuest->guest->phone : null,
                    email: $canViewGuests ? $unitGuest->guest->email : null,
                    nationalityCode: $canViewGuests ? $unitGuest->guest->nationality_code : null,
                    unitId: (int) $unitId,
                    unitLabel: $unitLabel,
                    unitStatus: $unit->status,
                    isPrimary: $unitGuest->is_primary,
                    isBooker: $isBooker,
                    roles: $roles,
                );
            }
        }

        return $rows;
    }
}
