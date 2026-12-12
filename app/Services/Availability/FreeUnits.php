<?php

declare(strict_types=1);

namespace App\Services\Availability;

use App\Enums\Rooms\SellUnit;
use App\Models\Property\PropertySetting;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Lists specific rooms, beds, or whole dorm rooms that are free on every night of a stay.
 */
final class FreeUnits
{
    public function __construct(
        private AvailabilityService $availability,
        private OccupancySources $sources,
    ) {}

    /**
     * @return list<FreeUnit>
     */
    public function forStay(
        RoomType $roomType,
        CarbonInterface $arrival,
        CarbonInterface $departure,
        ?int $exceptUnitId = null,
        ?string $arrivalTime = null,
        ?string $departureTime = null,
    ): array {
        $range = $this->stayRange($arrival, $departure);

        if ($range === null) {
            return [];
        }

        [$first, $last] = $range;
        $unitsByRoom = $this->availability->unitsByRoom($roomType);
        $taken = $this->takenNights($roomType, $unitsByRoom, $first, $last, $exceptUnitId, $arrivalTime, $departureTime);
        $isBed = $roomType->sell_unit === SellUnit::Bed;
        $rooms = Room::query()->whereIn('id', array_keys($unitsByRoom))->orderBy('position')->orderBy('id')->get(['id', 'number']);
        $beds = $isBed ? Bed::query()->whereIn('room_id', array_keys($unitsByRoom))->get(['id', 'room_id', 'label'])->keyBy('id') : collect();
        $free = [];

        foreach ($rooms as $room) {
            foreach ($unitsByRoom[$room->id] as $unitId) {
                if (isset($taken[$unitId])) {
                    continue;
                }

                $free[] = new FreeUnit(
                    id: $unitId,
                    label: $isBed ? $room->number.' · '.$beds[$unitId]->label : $room->number,
                );
            }
        }

        return $free;
    }

    /**
     * Dorm rooms whose every active bed is free on every night of the stay (eligible for whole-room buyout).
     *
     * @return list<WholeRoom>
     */
    public function wholeRooms(RoomType $roomType, CarbonInterface $arrival, CarbonInterface $departure): array
    {
        $range = $this->stayRange($arrival, $departure);

        if ($range === null || $roomType->sell_unit !== SellUnit::Bed) {
            return [];
        }

        [$first, $last] = $range;
        $unitsByRoom = array_filter($this->availability->unitsByRoom($roomType), static fn (array $bedIds): bool => $bedIds !== []);

        if ($unitsByRoom === []) {
            return [];
        }

        $taken = $this->takenNights($roomType, $unitsByRoom, $first, $last, null, null, null);
        $beds = Bed::query()->whereIn('room_id', array_keys($unitsByRoom))->orderBy('label')->orderBy('id')->get(['id', 'room_id'])->groupBy('room_id');
        $rooms = Room::query()->whereIn('id', array_keys($unitsByRoom))->orderBy('position')->orderBy('id')->get(['id', 'number']);
        $whole = [];

        foreach ($rooms as $room) {
            $bedIds = $unitsByRoom[$room->id];

            if (array_any($bedIds, static fn (int $bedId): bool => isset($taken[$bedId]))) {
                continue;
            }

            $ordered = array_values(array_filter(
                array_map(intval(...), $beds->get($room->id, collect())->pluck('id')->all()),
                static fn (int $id): bool => in_array($id, $bedIds, true),
            ));
            $whole[] = new WholeRoom($room->id, $room->number, $ordered);
        }

        return $whole;
    }

    public function isSellable(RoomType $roomType, int $unitId): bool
    {
        return array_any($this->availability->unitsByRoom($roomType), static fn (array $ids): bool => in_array($unitId, $ids, true));
    }

    public function firstTakenNight(
        RoomType $roomType,
        int $unitId,
        CarbonInterface $arrival,
        CarbonInterface $departure,
        ?int $exceptUnitId = null,
        ?string $arrivalTime = null,
        ?string $departureTime = null,
    ): ?CarbonImmutable {
        $range = $this->stayRange($arrival, $departure);

        if ($range === null) {
            return null;
        }

        [$first, $last] = $range;
        $dates = $this->takenNights($roomType, $this->availability->unitsByRoom($roomType), $first, $last, $exceptUnitId, $arrivalTime, $departureTime)[$unitId] ?? [];

        return $dates === [] ? null : CarbonImmutable::parse(min($dates));
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    private function stayRange(CarbonInterface $arrival, CarbonInterface $departure): ?array
    {
        $first = $arrival->toImmutable()->startOfDay();
        $last = $departure->toImmutable()->startOfDay()->subDay();

        return $last->lt($first) ? null : [$first, $last];
    }

    /**
     * @param  array<int, list<int>>  $unitsByRoom
     * @return array<int, list<string>>
     */
    private function takenNights(
        RoomType $roomType,
        array $unitsByRoom,
        CarbonImmutable $first,
        CarbonImmutable $last,
        ?int $exceptUnitId,
        ?string $arrivalTime,
        ?string $departureTime,
    ): array {
        $taken = [];

        foreach ($this->availability->blockedUnits($roomType, $unitsByRoom, $first, $last) as $date => $ids) {
            foreach (array_keys($ids) as $id) {
                $taken[$id][] = $date;
            }
        }

        foreach ($this->sources->occupancy()->assignedNights($roomType, $unitsByRoom, $first, $last, $exceptUnitId) as $unitId => $dates) {
            $taken[$unitId] = [...($taken[$unitId] ?? []), ...$dates];
        }

        if ($roomType->sell_unit === SellUnit::Room && $unitsByRoom !== []) {
            $settings = PropertySetting::query()->where('property_id', $roomType->property_id)->first();
            $arrives = $this->normalize($arrivalTime ?? $settings->check_in_time ?? '15:00');
            $departs = $this->normalize($departureTime ?? $settings->check_out_time ?? '11:00');

            $dayUses = $this->sources->occupancy()->dayUseTakenNights(
                $roomType,
                array_keys($unitsByRoom),
                $first,
                $last,
                $exceptUnitId,
                $arrives,
                $departs,
            );

            foreach ($dayUses as $roomId => $dates) {
                $taken[$roomId] = [...($taken[$roomId] ?? []), ...$dates];
            }
        }

        return $taken;
    }

    private function normalize(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }
}
