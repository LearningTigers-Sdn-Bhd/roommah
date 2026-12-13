<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Performance;

use App\Models\Property\Property;
use Carbon\CarbonImmutable;

/**
 * Default provider before Phase 13 Night Audit ships: reports no persisted historical statistics
 * so unavailable historical metrics explicitly surface as null rather than fabricated zeros.
 */
final class NullAuditedDailyStatsProvider implements AuditedDailyStatsProvider
{
    /**
     * @return array<string, DailyStatRow>
     */
    public function forRange(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return [];
    }

    public function earliestDate(Property $property): ?CarbonImmutable
    {
        return null;
    }
}
