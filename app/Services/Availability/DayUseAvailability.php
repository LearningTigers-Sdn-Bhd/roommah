<?php

declare(strict_types=1);

namespace App\Services\Availability;

use App\Enums\Rooms\SellUnit;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds active rooms of a Room room type that are free for a day-use time window on a date.
 * Day use never affects overnight room counts.
 */
final class DayUseAvailability
{
    public function __construct(
        private OccupancySources $sources,
    ) {}

    /**
     * @param  string  $startsAt  `H:i` or `H:i:s`
     * @param  string  $endsAt  `H:i` or `H:i:s`
     * @return list<FreeUnit>
     */
    public function freeRooms(
        RoomType $roomType,
        CarbonInterface $date,
        string $startsAt,
        string $endsAt,
        ?int $exceptUnitId = null,
    ): array {
        if ($roomType->sell_unit !== SellUnit::Room) {
            return [];
        }

        $start = $this->normalize($startsAt);
        $end = $this->normalize($endsAt);

        if ($end <= $start) {
            return [];
        }

        $rooms = $this->activeRooms($roomType);
        $roomIds = array_values(array_map(intval(...), $rooms->modelKeys()));

        if ($roomIds === []) {
            return [];
        }

        $day = $date->toImmutable()->startOfDay();
        $busy = $this->blockedRoomIds($roomType->property_id, $roomIds, $day->toDateString())
            + $this->sources->occupancy()->busyDayUseRoomIds($roomType, $roomIds, $day, $start, $end, $exceptUnitId);

        return array_values($rooms
            ->reject(static fn (Room $room): bool => isset($busy[$room->id]))
            ->map(static fn (Room $room): FreeUnit => new FreeUnit($room->id, $room->number))
            ->values()
            ->all());
    }

    public function isFree(
        RoomType $roomType,
        int $roomId,
        CarbonInterface $date,
        string $startsAt,
        string $endsAt,
        ?int $exceptUnitId = null,
    ): bool {
        return array_any(
            $this->freeRooms($roomType, $date, $startsAt, $endsAt, $exceptUnitId),
            static fn (FreeUnit $room): bool => $room->id === $roomId,
        );
    }

    public function hasLiveBlockBetween(
        int $propertyId,
        int $roomId,
        CarbonInterface $date,
        string $from,
        string $until,
    ): bool {
        return $this->sources->occupancy()->hasLiveDayUseBetween(
            $propertyId,
            $roomId,
            $date->toImmutable()->startOfDay(),
            $this->normalize($from),
            $this->normalize($until),
        );
    }

    /**
     * @return Collection<int, Room>
     */
    private function activeRooms(RoomType $roomType): Collection
    {
        return Room::query()
            ->where('property_id', $roomType->property_id)
            ->where('room_type_id', $roomType->id)
            ->active()
            ->orderBy('position')
            ->orderBy('id')
            ->get(['id', 'number']);
    }

    /**
     * @param  list<int>  $roomIds
     * @return array<int, true>
     */
    private function blockedRoomIds(int $propertyId, array $roomIds, string $day): array
    {
        $busy = [];

        $blocked = RoomBlock::query()
            ->where('property_id', $propertyId)
            ->whereIn('room_id', $roomIds)
            ->whereNull('bed_id')
            ->open()
            ->overlapping($day, $day)
            ->pluck('room_id');

        foreach ($blocked as $roomId) {
            $busy[(int) $roomId] = true;
        }

        return $busy;
    }

    private function normalize(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }
}
