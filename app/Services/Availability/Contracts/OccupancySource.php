<?php

declare(strict_types=1);

namespace App\Services\Availability\Contracts;

use App\Models\Rooms\RoomType;
use Carbon\CarbonImmutable;

/**
 * Provides reservation-side occupancy data to the Availability module without creating an upward dependency.
 */
interface OccupancySource
{
    /**
     * Count inventory-holding booked units per room type and night (`Y-m-d`).
     *
     * @param  list<int>  $roomTypeIds
     * @return array<int, array<string, int>>
     */
    public function bookedByNight(
        int $propertyId,
        array $roomTypeIds,
        CarbonImmutable $firstNight,
        CarbonImmutable $lastNight,
    ): array;

    /**
     * Assigned nights (`Y-m-d`) keyed by room id (for Room types) or bed id (for Bed types).
     *
     * @param  array<int, list<int>>  $unitsByRoom
     * @return array<int, list<string>>
     */
    public function assignedNights(
        RoomType $roomType,
        array $unitsByRoom,
        CarbonImmutable $firstNight,
        CarbonImmutable $lastNight,
        ?int $exceptUnitId = null,
    ): array;

    /**
     * Nights (`Y-m-d`) on which each room is taken by a live day-use block overlapping arrival/departure times.
     *
     * @param  list<int>  $roomIds
     * @return array<int, list<string>>
     */
    public function dayUseTakenNights(
        RoomType $roomType,
        array $roomIds,
        CarbonImmutable $firstNight,
        CarbonImmutable $lastNight,
        ?int $exceptUnitId,
        string $arrivalTime,
        string $departureTime,
    ): array;

    /**
     * Room ids occupied during the given day-use window by overnight stays or other live day-use blocks.
     *
     * @param  list<int>  $roomIds
     * @return array<int, true>
     */
    public function busyDayUseRoomIds(
        RoomType $roomType,
        array $roomIds,
        CarbonImmutable $date,
        string $startsAt,
        string $endsAt,
        ?int $exceptUnitId = null,
    ): array;

    /**
     * Whether a live day-use block occupies the given room during the time window on the date.
     */
    public function hasLiveDayUseBetween(
        int $propertyId,
        int $roomId,
        CarbonImmutable $date,
        string $from,
        string $until,
    ): bool;
}
