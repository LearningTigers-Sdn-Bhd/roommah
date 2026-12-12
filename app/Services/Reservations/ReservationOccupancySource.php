<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Models\Reservations\UnitDayUse;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Bed;
use App\Models\Rooms\RoomType;
use App\Services\Availability\Contracts\OccupancySource;
use Carbon\CarbonImmutable;

final class ReservationOccupancySource implements OccupancySource
{
    /**
     * @param  list<int>  $roomTypeIds
     * @return array<int, array<string, int>>
     */
    public function bookedByNight(
        int $propertyId,
        array $roomTypeIds,
        CarbonImmutable $firstNight,
        CarbonImmutable $lastNight,
    ): array {
        $booked = [];
        $bedsPerRoom = Bed::query()->whereNull('beds.archived_at')
            ->join('rooms', 'rooms.id', '=', 'beds.room_id')
            ->where('rooms.property_id', $propertyId)
            ->whereIn('rooms.room_type_id', $roomTypeIds)
            ->groupBy('beds.room_id')
            ->selectRaw('beds.room_id, count(*) as capacity');

        $rows = UnitNight::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->join('room_types', 'room_types.id', '=', 'reservation_units.room_type_id')
            ->leftJoinSub($bedsPerRoom, 'room_bed_capacity', 'room_bed_capacity.room_id', '=', 'unit_nights.room_id')
            ->where('reservation_units.property_id', $propertyId)
            ->whereIn('reservation_units.room_type_id', $roomTypeIds)
            ->whereIn('reservation_units.status', $this->holdingStatuses())
            ->whereBetween('unit_nights.date', [$firstNight->toDateString(), $lastNight->toDateString()])
            ->groupBy('reservation_units.room_type_id', 'unit_nights.date')
            ->selectRaw(
                'reservation_units.room_type_id as room_type_id, unit_nights.date as night,
                 sum(CASE WHEN room_types.sell_unit = ? AND unit_nights.room_id IS NOT NULL
                     THEN coalesce(room_bed_capacity.capacity, 0) ELSE 1 END) as booked',
                [SellUnit::Bed->value],
            )
            ->toBase()
            ->get();

        foreach ($rows as $row) {
            $booked[(int) $row->room_type_id][(string) $row->night] = (int) $row->booked;
        }

        return $booked;
    }

    /**
     * @param  array<int, list<int>>  $unitsByRoom
     * @return array<int, list<string>>
     */
    public function assignedNights(
        RoomType $roomType,
        array $unitsByRoom,
        CarbonImmutable $firstNight,
        CarbonImmutable $lastNight,
        ?int $exceptUnitId = null,
    ): array {
        $taken = [];

        $assigned = UnitNight::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->where('reservation_units.property_id', $roomType->property_id)
            ->where('reservation_units.room_type_id', $roomType->id)
            ->whereIn('reservation_units.status', $this->holdingStatuses())
            ->whereBetween('unit_nights.date', [$firstNight->toDateString(), $lastNight->toDateString()])
            ->when($exceptUnitId !== null, static fn ($query) => $query->where('reservation_units.id', '!=', $exceptUnitId))
            ->where(static fn ($query) => $query->whereNotNull('unit_nights.room_id')->orWhereNotNull('unit_nights.bed_id'))
            ->get(['unit_nights.room_id', 'unit_nights.bed_id', 'unit_nights.date']);

        foreach ($assigned as $night) {
            $date = $night->date->toDateString();

            if ($roomType->sell_unit === SellUnit::Bed && $night->room_id !== null && isset($unitsByRoom[$night->room_id])) {
                foreach ($unitsByRoom[$night->room_id] as $bedId) {
                    $taken[$bedId][] = $date;
                }

                continue;
            }

            $unitId = (int) ($night->bed_id ?? $night->room_id);
            $taken[$unitId][] = $date;
        }

        return $taken;
    }

    /**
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
    ): array {
        if ($roomType->sell_unit !== SellUnit::Room || $roomIds === []) {
            return [];
        }

        $first = $firstNight->toDateString();
        $last = $lastNight->toDateString();
        $departureDate = $lastNight->addDay()->toDateString();

        $blocks = UnitDayUse::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_day_uses.reservation_unit_id')
            ->where('reservation_units.property_id', $roomType->property_id)
            ->whereIn('reservation_units.status', $this->holdingStatuses())
            ->whereIn('unit_day_uses.room_id', $roomIds)
            ->whereNull('unit_day_uses.released_at')
            ->whereNull('unit_day_uses.vacated_at')
            ->whereBetween('unit_day_uses.date', [$first, $departureDate])
            ->when($exceptUnitId !== null, static fn ($query) => $query->where('reservation_units.id', '!=', $exceptUnitId))
            ->get(['unit_day_uses.room_id', 'unit_day_uses.date', 'unit_day_uses.starts_at', 'unit_day_uses.ends_at']);

        $taken = [];

        foreach ($blocks as $block) {
            $date = $block->date->toDateString();

            if ($date === $first) {
                $overlaps = $block->ends_at > $arrivalTime;
                $night = $date;
            } elseif ($date === $departureDate) {
                $overlaps = $block->starts_at < $departureTime;
                $night = $last;
            } else {
                $overlaps = true;
                $night = $date;
            }

            if ($overlaps && $block->room_id !== null) {
                $taken[(int) $block->room_id][] = $night;
            }
        }

        return $taken;
    }

    /**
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
    ): array {
        if ($roomIds === []) {
            return [];
        }

        $day = $date->toDateString();
        $busy = [];

        $nights = UnitNight::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->where('reservation_units.property_id', $roomType->property_id)
            ->whereIn('reservation_units.status', $this->holdingStatuses())
            ->where('reservation_units.stay_type', StayType::Overnight->value)
            ->whereIn('unit_nights.room_id', $roomIds)
            ->whereBetween('unit_nights.date', [$date->subDay()->toDateString(), $day])
            ->when($exceptUnitId !== null, static fn ($query) => $query->where('reservation_units.id', '!=', $exceptUnitId))
            ->get([
                'unit_nights.reservation_unit_id',
                'unit_nights.room_id',
                'unit_nights.date',
                'reservation_units.arrival_time',
                'reservation_units.departure_time',
            ]);

        $before = $nights->filter(static fn (UnitNight $night): bool => $night->date->toDateString() !== $day)->groupBy('room_id');
        $onDate = $nights->filter(static fn (UnitNight $night): bool => $night->date->toDateString() === $day)->groupBy('room_id');

        foreach ($onDate as $roomId => $rows) {
            foreach ($rows as $night) {
                $stayedThrough = ($before->get($roomId) ?? collect())->contains('reservation_unit_id', $night->reservation_unit_id);

                if ($stayedThrough || $endsAt > $this->normalize((string) $night->getAttribute('arrival_time'))) {
                    $busy[(int) $roomId] = true;
                }
            }
        }

        foreach ($before as $roomId => $rows) {
            foreach ($rows as $night) {
                $stayedThrough = ($onDate->get($roomId) ?? collect())->contains('reservation_unit_id', $night->reservation_unit_id);

                if (! $stayedThrough && $startsAt < $this->normalize((string) $night->getAttribute('departure_time'))) {
                    $busy[(int) $roomId] = true;
                }
            }
        }

        $dayUses = UnitDayUse::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_day_uses.reservation_unit_id')
            ->where('reservation_units.property_id', $roomType->property_id)
            ->whereIn('reservation_units.status', $this->holdingStatuses())
            ->whereIn('unit_day_uses.room_id', $roomIds)
            ->whereNull('unit_day_uses.released_at')
            ->whereDate('unit_day_uses.date', $day)
            ->where('unit_day_uses.starts_at', '<', $endsAt)
            ->whereRaw('COALESCE(unit_day_uses.vacated_at, unit_day_uses.ends_at) > ?', [$startsAt])
            ->when($exceptUnitId !== null, static fn ($query) => $query->where('reservation_units.id', '!=', $exceptUnitId))
            ->pluck('unit_day_uses.room_id');

        foreach ($dayUses as $roomId) {
            $busy[(int) $roomId] = true;
        }

        return $busy;
    }

    public function hasLiveDayUseBetween(
        int $propertyId,
        int $roomId,
        CarbonImmutable $date,
        string $from,
        string $until,
    ): bool {
        return UnitDayUse::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_day_uses.reservation_unit_id')
            ->where('reservation_units.property_id', $propertyId)
            ->whereIn('reservation_units.status', $this->holdingStatuses())
            ->where('unit_day_uses.room_id', $roomId)
            ->whereNull('unit_day_uses.released_at')
            ->whereDate('unit_day_uses.date', $date->toDateString())
            ->where('unit_day_uses.starts_at', '<', $until)
            ->whereRaw('COALESCE(unit_day_uses.vacated_at, unit_day_uses.ends_at) > ?', [$from])
            ->exists();
    }

    /**
     * @return list<string>
     */
    private function holdingStatuses(): array
    {
        return array_map(static fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory());
    }

    private function normalize(string $time): string
    {
        return strlen($time) === 5 ? $time.':00' : $time;
    }
}
