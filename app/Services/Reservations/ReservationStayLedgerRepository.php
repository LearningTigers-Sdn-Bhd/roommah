<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Reservations\UnitStatus;
use App\Models\Guests\Guest;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\ReservationUnitTaxWaiver;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitDayUse;
use App\Models\Reservations\UnitGuest;
use App\Models\Reservations\UnitNight;
use App\Services\Folio\Contracts\BillableAddOn;
use App\Services\Folio\Contracts\BillableNight;
use App\Services\Folio\Contracts\BillableUnit;
use App\Services\Folio\Contracts\StayLedgerRepository;
use Carbon\CarbonImmutable;

final class ReservationStayLedgerRepository implements StayLedgerRepository
{
    public function lockUnit(int $propertyId, int $unitId): ?BillableUnit
    {
        return ReservationUnit::query()->where('property_id', $propertyId)->lockForUpdate()->find($unitId);
    }

    public function findUnitForReservation(int $reservationId, int $unitId): ?BillableUnit
    {
        return ReservationUnit::query()
            ->where('reservation_id', $reservationId)
            ->find($unitId);
    }

    public function bookerNationalityCode(int $reservationId): ?string
    {
        $guestId = Reservation::query()->whereKey($reservationId)->value('booker_guest_id');

        if ($guestId === null) {
            return null;
        }

        return Guest::query()->whereKey((int) $guestId)->value('nationality_code');
    }

    public function nationalityForLineSource(?string $sourceType, ?int $sourceId): ?string
    {
        if ($sourceType === null || $sourceId === null) {
            return null;
        }

        $unitId = match ($sourceType) {
            (new ReservationUnit)->getMorphClass() => $sourceId,
            (new UnitNight)->getMorphClass() => UnitNight::query()->whereKey($sourceId)->value('reservation_unit_id'),
            (new UnitAddOn)->getMorphClass() => UnitAddOn::query()->whereKey($sourceId)->value('reservation_unit_id'),
            default => null,
        };

        if ($unitId === null) {
            return null;
        }

        $unit = ReservationUnit::query()->find((int) $unitId);

        return $unit instanceof ReservationUnit ? $this->nationalityForUnit($unit) : null;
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

    public function findNightForUnit(int $unitId, CarbonImmutable $date): ?BillableNight
    {
        return UnitNight::query()
            ->where('reservation_unit_id', $unitId)
            ->whereDate('date', $date->toDateString())
            ->with('ratePlan')
            ->first();
    }

    public function hasEarlierNight(int $unitId, CarbonImmutable $date): bool
    {
        return UnitNight::query()
            ->where('reservation_unit_id', $unitId)
            ->whereDate('date', '<', $date->toDateString())
            ->exists();
    }

    /**
     * @return list<array{id: int, date: string}>
     */
    public function nightsInRange(int $unitId, CarbonImmutable $from, CarbonImmutable $before): array
    {
        return array_values(UnitNight::query()
            ->where('reservation_unit_id', $unitId)
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<', $before->toDateString())
            ->orderBy('date')
            ->get(['id', 'date'])
            ->map(static fn (UnitNight $night): array => [
                'id' => $night->id,
                'date' => $night->date->toDateString(),
            ])
            ->all());
    }

    /**
     * @return list<int>
     */
    public function unpostedAddOnIdsInRange(int $unitId, CarbonImmutable $from, CarbonImmutable $before): array
    {
        return array_values(array_map(
            intval(...),
            UnitAddOn::query()
                ->where('reservation_unit_id', $unitId)
                ->whereNull('folio_line_id')
                ->whereDate('service_date', '>=', $from->toDateString())
                ->whereDate('service_date', '<', $before->toDateString())
                ->orderBy('id')
                ->pluck('id')
                ->all(),
        ));
    }

    /**
     * @return list<int>
     */
    public function scheduledAddOnIdsForProperty(int $propertyId, CarbonImmutable $date): array
    {
        return array_values(array_map(
            intval(...),
            UnitAddOn::query()
                ->whereDate('service_date', $date->toDateString())
                ->whereNull('folio_line_id')
                ->whereHas('reservationUnit', static fn ($units) => $units
                    ->where('property_id', $propertyId)
                    ->where('status', UnitStatus::CheckedIn->value))
                ->orderBy('id')
                ->pluck('id')
                ->all(),
        ));
    }

    /**
     * @return array{unit: BillableUnit, addOn: BillableAddOn}|null
     */
    public function lockAddOnWithUnit(int $propertyId, int $addOnId): ?array
    {
        $unit = ReservationUnit::query()
            ->where('property_id', $propertyId)
            ->whereHas('addOns', static fn ($query) => $query->whereKey($addOnId))
            ->lockForUpdate()
            ->first();

        if (! $unit instanceof ReservationUnit) {
            return null;
        }

        $addOn = $unit->addOns()->with(['chargeItem.transactionCode', 'ageGroup'])->lockForUpdate()->find($addOnId);

        if (! $addOn instanceof UnitAddOn) {
            return null;
        }

        return ['unit' => $unit, 'addOn' => $addOn];
    }

    /**
     * @return array{amount: string, starts_at: string, ends_at: string, date: string}|null
     */
    public function dayUseBlockForUnit(int $unitId): ?array
    {
        $block = UnitDayUse::query()->where('reservation_unit_id', $unitId)->first();

        if (! $block instanceof UnitDayUse) {
            return null;
        }

        return [
            'amount' => (string) $block->amount,
            'starts_at' => $block->starts_at,
            'ends_at' => $block->ends_at,
            'date' => $block->date->toDateString(),
        ];
    }
}
