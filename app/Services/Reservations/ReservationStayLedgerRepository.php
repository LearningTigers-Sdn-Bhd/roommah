<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\ReservationUnitTaxWaiver;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitGuest;
use App\Services\Folio\Contracts\BillableAddOn;
use App\Services\Folio\Contracts\BillableUnit;
use App\Services\Folio\Contracts\StayLedgerRepository;
use Carbon\CarbonImmutable;

final class ReservationStayLedgerRepository implements StayLedgerRepository
{
    public function lockUnit(int $unitId): BillableUnit
    {
        return ReservationUnit::query()->lockForUpdate()->findOrFail($unitId);
    }

    public function lockAddOnForUnit(int $unitId, int $addOnId): ?BillableAddOn
    {
        return UnitAddOn::query()
            ->where('reservation_unit_id', $unitId)
            ->whereKey($addOnId)
            ->lockForUpdate()
            ->first();
    }

    public function nationalityForUnit(BillableUnit $unit): ?string
    {
        $primary = UnitGuest::query()
            ->where('reservation_unit_id', $unit->unitId())
            ->where('is_primary', true)
            ->with('guest')
            ->first();

        if ($primary !== null) {
            return $primary->guest->nationality_code;
        }

        /** @var ReservationUnit $model */
        $model = $unit->asModel();
        $model->loadMissing('reservation.booker');

        return $model->reservation->booker->nationality_code;
    }

    public function earliestArrivalDate(int $reservationId): ?CarbonImmutable
    {
        $arrival = ReservationUnit::query()
            ->where('reservation_id', $reservationId)
            ->min('arrival_date');

        return is_string($arrival) ? CarbonImmutable::parse($arrival)->startOfDay() : null;
    }

    /**
     * @return list<int>
     */
    public function waivedTaxIdsForUnit(int $unitId): array
    {
        return array_values(array_map(
            intval(...),
            ReservationUnitTaxWaiver::query()
                ->where('reservation_unit_id', $unitId)
                ->pluck('tax_id')
                ->all(),
        ));
    }
}
