<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Performance;

use App\Models\Property\Property;
use Carbon\CarbonImmutable;

/**
 * Extension point for Phase 13 Night Audit's persisted `daily_statistics` table.
 * Historical dates without audited rows must be omitted (never fabricated as zero).
 */
interface AuditedDailyStatsProvider
{
    /**
     * Returns audited daily rows keyed by `Y-m-d` date string.
     *
     * @return array<string, DailyStatRow>
     */
    public function forRange(Property $property, CarbonImmutable $from, CarbonImmutable $to): array;

    public function earliestDate(Property $property): ?CarbonImmutable;
}
