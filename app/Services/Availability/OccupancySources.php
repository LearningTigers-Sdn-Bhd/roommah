<?php

declare(strict_types=1);

namespace App\Services\Availability;

use App\Services\Availability\Contracts\HoldSource;
use App\Services\Availability\Contracts\OccupancySource;
use Carbon\CarbonImmutable;

/**
 * Single aggregation point for everything that consumes overnight inventory (booked stays and temporary holds).
 * Phase 16 plugs live checkout holds into HoldSource without changing AvailabilityService.
 */
final class OccupancySources
{
    public function __construct(
        private OccupancySource $occupancy,
        private HoldSource $holds,
    ) {}

    /**
     * @param  list<int>  $roomTypeIds
     * @return array{booked: array<int, array<string, int>>, held: array<int, array<string, int>>}
     */
    public function demandByNight(
        int $propertyId,
        array $roomTypeIds,
        CarbonImmutable $firstNight,
        CarbonImmutable $lastNight,
    ): array {
        if ($roomTypeIds === []) {
            return ['booked' => [], 'held' => []];
        }

        return [
            'booked' => $this->occupancy->bookedByNight($propertyId, $roomTypeIds, $firstNight, $lastNight),
            'held' => $this->holds->heldByNight($propertyId, $roomTypeIds, $firstNight, $lastNight),
        ];
    }

    public function occupancy(): OccupancySource
    {
        return $this->occupancy;
    }
}
