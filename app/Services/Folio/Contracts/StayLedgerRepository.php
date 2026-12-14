<?php

declare(strict_types=1);

namespace App\Services\Folio\Contracts;

use Carbon\CarbonImmutable;

/**
 * Provides reservation/stay reads and row locks to Folio (Level 5) without upward imports.
 */
interface StayLedgerRepository
{
    public function lockUnit(int $propertyId, int $unitId): ?BillableUnit;

    public function findUnitForReservation(int $reservationId, int $unitId): ?BillableUnit;

    public function bookerNationalityCode(int $reservationId): ?string;

    public function nationalityForLineSource(?string $sourceType, ?int $sourceId): ?string;

    public function lockAddOnForUnit(int $unitId, int $addOnId): ?BillableAddOn;

    public function nationalityForUnit(BillableUnit $unit): ?string;

    public function earliestArrivalDate(int $reservationId): ?CarbonImmutable;

    /**
     * @return list<int>
     */
    public function waivedTaxIdsForUnit(int $unitId): array;

    public function findNightForUnit(int $unitId, CarbonImmutable $date): ?BillableNight;

    public function hasEarlierNight(int $unitId, CarbonImmutable $date): bool;

    /**
     * @return list<array{id: int, date: string}>
     */
    public function nightsInRange(int $unitId, CarbonImmutable $from, CarbonImmutable $before): array;

    /**
     * @return list<int>
     */
    public function unpostedAddOnIdsInRange(int $unitId, CarbonImmutable $from, CarbonImmutable $before): array;

    /**
     * @return list<int>
     */
    public function scheduledAddOnIdsForProperty(int $propertyId, CarbonImmutable $date): array;

    /**
     * Lock the unit owning the add-on and return both models, or null if not found.
     *
     * @return array{unit: BillableUnit, addOn: BillableAddOn}|null
     */
    public function lockAddOnWithUnit(int $propertyId, int $addOnId): ?array;

    /**
     * @return array{amount: string, starts_at: string, ends_at: string, date: string}|null
     */
    public function dayUseBlockForUnit(int $unitId): ?array;
}
