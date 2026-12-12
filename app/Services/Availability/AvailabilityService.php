<?php

declare(strict_types=1);

namespace App\Services\Availability;

use App\Enums\Rooms\SellUnit;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Collection;
use InvalidArgumentException;

/**
 * Calculates live overnight availability per room type from source tables (rooms, beds, blocks,
 * booked stays, and holds). Never stores availability and never locks; writers use ClaimInventory.
 */
final class AvailabilityService
{
    public function __construct(
        private OccupancySources $sources,
    ) {}

    /**
     * One NightAvailability row per night in [arrival, departure).
     *
     * @return list<NightAvailability>
     */
    public function nights(RoomType $roomType, CarbonInterface $arrival, CarbonInterface $departure): array
    {
        return $this->nightsForRoomTypes([$roomType], $arrival, $departure)[$roomType->id];
    }

    /**
     * Batch availability for multiple room types of one property in a fixed number of queries.
     *
     * @param  iterable<RoomType>  $roomTypes
     * @return array<int, list<NightAvailability>>
     */
    public function nightsForRoomTypes(iterable $roomTypes, CarbonInterface $arrival, CarbonInterface $departure): array
    {
        $roomTypes = collect($roomTypes)->keyBy('id');
        $first = $arrival->toImmutable()->startOfDay();
        $last = $departure->toImmutable()->startOfDay()->subDay();

        if ($roomTypes->isEmpty()) {
            return [];
        }

        $propertyId = $roomTypes->first()->property_id;

        if ($roomTypes->contains(static fn (RoomType $type): bool => $type->property_id !== $propertyId)) {
            throw new InvalidArgumentException('All room types in one availability query must belong to the same property.');
        }

        if ($last->lt($first)) {
            return $roomTypes->map(static fn (): array => [])->all();
        }

        $units = $this->unitsByRoomForTypes($roomTypes, $propertyId);
        $roomIds = array_merge(...array_map('array_keys', $units));
        $blocks = $roomIds === [] ? new EloquentCollection : $this->openBlocks($propertyId, $roomIds, $first, $last);
        $roomTypeIds = array_values(array_map(intval(...), $roomTypes->keys()->all()));
        $demand = $this->sources->demandByNight($propertyId, $roomTypeIds, $first, $last);

        $result = [];

        foreach ($roomTypes as $roomType) {
            $typeUnits = $units[$roomType->id];
            $blocked = $this->blockedFromBlocks($roomType, $typeUnits, $blocks, $first, $last);
            $total = array_sum(array_map('count', $typeUnits));
            $nights = [];

            for ($date = $first; $date->lte($last); $date = $date->addDay()) {
                $key = $date->toDateString();
                $nights[] = new NightAvailability(
                    date: $date,
                    total: $total,
                    blocked: count($blocked[$key] ?? []),
                    booked: $demand['booked'][$roomType->id][$key] ?? 0,
                    held: $demand['held'][$roomType->id][$key] ?? 0,
                );
            }

            $result[$roomType->id] = $nights;
        }

        return $result;
    }

    /**
     * Minimum available units across every night of the stay, or 0 for an empty/reversed range.
     */
    public function availableForStay(RoomType $roomType, CarbonInterface $arrival, CarbonInterface $departure): int
    {
        $nights = $this->nights($roomType, $arrival, $departure);

        return $nights === [] ? 0 : min(array_map(static fn (NightAvailability $night): int => $night->available, $nights));
    }

    /**
     * Sellable unit ids per active room: [roomId => [roomId]] for Room types, [roomId => [bedIds...]] for Bed types.
     *
     * @return array<int, list<int>>
     */
    public function unitsByRoom(RoomType $roomType): array
    {
        return $this->unitsByRoomForTypes(collect([$roomType->id => $roomType]), $roomType->property_id)[$roomType->id];
    }

    /**
     * Blocked unit ids keyed by date (`Y-m-d`) for one room type across [firstNight, lastNight].
     *
     * @param  array<int, list<int>>  $units
     * @return array<string, array<int, true>>
     */
    public function blockedUnits(
        RoomType $roomType,
        array $units,
        CarbonImmutable $firstNight,
        CarbonImmutable $lastNight,
    ): array {
        if ($units === []) {
            return [];
        }

        $blocks = $this->openBlocks($roomType->property_id, array_keys($units), $firstNight, $lastNight);

        return $this->blockedFromBlocks($roomType, $units, $blocks, $firstNight, $lastNight);
    }

    /**
     * @param  Collection<int, RoomType>  $roomTypes
     * @return array<int, array<int, list<int>>>
     */
    private function unitsByRoomForTypes(Collection $roomTypes, int $propertyId): array
    {
        $rooms = Room::query()
            ->where('property_id', $propertyId)
            ->whereIn('room_type_id', $roomTypes->keys()->all())
            ->active()
            ->get(['id', 'room_type_id']);

        $units = $roomTypes->map(static fn (): array => [])->all();
        $roomTypeByRoom = [];

        foreach ($rooms as $room) {
            $roomTypeByRoom[$room->id] = $room->room_type_id;
            $units[$room->room_type_id][$room->id] = $roomTypes[$room->room_type_id]->sell_unit === SellUnit::Room
                ? [$room->id]
                : [];
        }

        $bedRoomIds = array_keys(array_filter(
            $roomTypeByRoom,
            static fn (int $typeId): bool => $roomTypes[$typeId]->sell_unit === SellUnit::Bed,
        ));

        if ($bedRoomIds !== []) {
            foreach (Bed::query()->active()->whereIn('room_id', $bedRoomIds)->get(['id', 'room_id']) as $bed) {
                $units[$roomTypeByRoom[$bed->room_id]][$bed->room_id][] = $bed->id;
            }
        }

        return $units;
    }

    /**
     * @param  list<int>  $roomIds
     * @return EloquentCollection<int, RoomBlock>
     */
    private function openBlocks(
        int $propertyId,
        array $roomIds,
        CarbonImmutable $firstNight,
        CarbonImmutable $lastNight,
    ): EloquentCollection {
        return RoomBlock::query()
            ->where('property_id', $propertyId)
            ->whereIn('room_id', $roomIds)
            ->open()
            ->overlapping($firstNight->toDateString(), $lastNight->toDateString())
            ->get();
    }

    /**
     * @param  array<int, list<int>>  $units
     * @param  EloquentCollection<int, RoomBlock>  $blocks
     * @return array<string, array<int, true>>
     */
    private function blockedFromBlocks(
        RoomType $roomType,
        array $units,
        EloquentCollection $blocks,
        CarbonImmutable $firstNight,
        CarbonImmutable $lastNight,
    ): array {
        $blocked = [];

        foreach ($blocks as $block) {
            if (! isset($units[$block->room_id])) {
                continue;
            }

            if ($roomType->sell_unit === SellUnit::Room && $block->bed_id !== null) {
                continue;
            }

            $overlapStart = $block->starts_on->startOfDay()->max($firstNight);
            $overlapEnd = $block->ends_on->startOfDay()->min($lastNight);

            if ($overlapEnd->lt($overlapStart)) {
                continue;
            }

            $blockedIds = $block->bed_id === null
                ? $units[$block->room_id]
                : array_values(array_intersect([$block->bed_id], $units[$block->room_id]));

            for ($date = $overlapStart; $date->lte($overlapEnd); $date = $date->addDay()) {
                $key = $date->toDateString();

                foreach ($blockedIds as $id) {
                    $blocked[$key][$id] = true;
                }
            }
        }

        return $blocked;
    }
}
