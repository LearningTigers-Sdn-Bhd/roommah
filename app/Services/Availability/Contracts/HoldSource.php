<?php

declare(strict_types=1);

namespace App\Services\Availability\Contracts;

use Carbon\CarbonImmutable;

/**
 * Provides temporary checkout holds per room type and night.
 * Phase 16 replaces the default null implementation with live booking-engine holds.
 */
interface HoldSource
{
    /**
     * @param  list<int>  $roomTypeIds
     * @return array<int, array<string, int>>
     */
    public function heldByNight(
        int $propertyId,
        array $roomTypeIds,
        CarbonImmutable $firstNight,
        CarbonImmutable $lastNight,
    ): array;
}
