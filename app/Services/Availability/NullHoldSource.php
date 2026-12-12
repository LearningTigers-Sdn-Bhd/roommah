<?php

declare(strict_types=1);

namespace App\Services\Availability;

use App\Services\Availability\Contracts\HoldSource;
use Carbon\CarbonImmutable;

final class NullHoldSource implements HoldSource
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
    ): array {
        return [];
    }
}
