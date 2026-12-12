<?php

declare(strict_types=1);

namespace App\Services\Folio\Contracts;

use Carbon\CarbonImmutable;

/**
 * Provides reservation/stay reads and row locks to Folio (Level 5) without upward imports.
 */
interface StayLedgerRepository
{
    public function lockUnit(int $unitId): BillableUnit;

    public function lockAddOnForUnit(int $unitId, int $addOnId): ?BillableAddOn;

    public function nationalityForUnit(BillableUnit $unit): ?string;

    public function earliestArrivalDate(int $reservationId): ?CarbonImmutable;

    /**
     * @return list<int>
     */
    public function waivedTaxIdsForUnit(int $unitId): array;
}
