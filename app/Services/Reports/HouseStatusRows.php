<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\HouseStatusRow;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\RoomBlockReason;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\RoomBlock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * Builds the rows of the House status report for one date: who leaves by time, who arrives by time, a stay-over that
 * moved room, the other stay-overs, then the rooms blocked for owner use. One query for the units, one for their
 * nights, one for the room remarks and one for the blocks.
 */
final class HouseStatusRows
{
    /**
     * @param  list<int|string>|null  $rowKeys
     * @return list<HouseStatusRow>
     */
    public function build(Property $property, string $date, ?array $rowKeys = null): array
    {
        $previous = CarbonImmutable::parse($date)->subDay()->toDateString();
        $units = $this->units($property, $date);
        $nights = $this->nightRooms(array_values(array_map(intval(...), $units->pluck('id')->all())), [$previous, $date]);
        $remarks = $this->roomRemarks($nights);
        $wanted = $rowKeys === null ? null : array_map('strval', $rowKeys);
        $groups = [];

        foreach ($units as $unit) {
            $arrival = $unit->arrival_date->toDateString();
            $departure = $unit->departure_date->toDateString();
            $kind = match (true) {
                $unit->stay_type === StayType::DayUse && $arrival === $date => 'in',
                $departure === $date && $unit->stay_type !== StayType::DayUse => 'out',
                $arrival === $date => 'in',
                default => 'occ',
            };
            $label = $nights[$unit->id][$date]
                ?? $nights[$unit->id][$previous]
                ?? ['room' => null, 'label' => null];
            $oldRoom = $nights[$unit->id][$previous]['room'] ?? null;
            $isMove = $kind === 'occ' && $oldRoom !== null && $label['room'] !== null && $oldRoom !== $label['room'];
            $time = $kind === 'out' ? substr($unit->departure_time, 0, 5) : substr($unit->arrival_time, 0, 5);
            $group = match (true) {
                $isMove => __('Room move'),
                $kind === 'out' => __('Out · :time', ['time' => $time]),
                $kind === 'in' => __('In · :time', ['time' => $time]),
                default => __('OCC (stay-over)'),
            };
            $room = (string) ($label['label'] ?? $unit->wholeRoom->number ?? $unit->roomType->name);
            $row = new HouseStatusRow(
                key: 'unit:'.$unit->id,
                group: $group,
                room: $room,
                type: $unit->roomType->name,
                pax: $unit->adults + $unit->children,
                flags: $this->flags($unit),
                remark: $label['room'] === null ? '' : (string) ($remarks[$label['room']] ?? ''),
            );
            $this->add($groups, $row, $wanted);

            if ($isMove) {
                $this->add($groups, new HouseStatusRow(
                    key: 'move:'.$unit->id,
                    group: __('Room move'),
                    room: (string) ($nights[$unit->id][$previous]['label'] ?? $oldRoom),
                    type: $unit->roomType->name,
                    pax: $unit->adults + $unit->children,
                    flags: '',
                    remark: __('Moved from :from to :to', ['from' => $nights[$unit->id][$previous]['label'] ?? '', 'to' => $label['label'] ?? '']),
                ), $wanted);
            }
        }

        foreach ($this->managementBlocks($property, $date) as $block) {
            $this->add($groups, new HouseStatusRow(
                key: 'management:'.$block->id,
                group: __('Management'),
                room: $block->room->number.($block->bed_id === null ? '' : ' · '.($block->bed->label ?? '')),
                type: $block->room->roomType->name,
                pax: 0,
                flags: '',
                remark: (string) ($block->notes ?? ''),
            ), $wanted);
        }

        return $this->ordered($groups);
    }

    /**
     * @param  array<string, list<HouseStatusRow>>  $groups
     * @param  list<string>|null  $wanted
     */
    private function add(array &$groups, HouseStatusRow $row, ?array $wanted): void
    {
        if ($wanted === null || in_array($row->key, $wanted, true)) {
            $groups[$row->group][] = $row;
        }
    }

    /**
     * @param  array<string, list<HouseStatusRow>>  $groups
     * @return list<HouseStatusRow>
     */
    private function ordered(array $groups): array
    {
        $out = array_filter($groups, static fn (string $name): bool => str_starts_with($name, 'Out · '), ARRAY_FILTER_USE_KEY);
        $in = array_filter($groups, static fn (string $name): bool => str_starts_with($name, 'In · '), ARRAY_FILTER_USE_KEY);
        ksort($out);
        ksort($in);
        $rows = [];

        foreach ([...$out, ...$in] as $group) {
            array_push($rows, ...$group);
        }

        foreach ([__('Room move'), __('OCC (stay-over)'), __('Management')] as $name) {
            array_push($rows, ...($groups[$name] ?? []));
        }

        return $rows;
    }

    /** @return Builder<ReservationUnit> */
    private function holding(Property $property): Builder
    {
        return ReservationUnit::query()
            ->where('reservation_units.property_id', $property->id)
            ->whereIn('reservation_units.status', array_map(static fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()));
    }

    /** @return EloquentCollection<int, ReservationUnit> */
    private function units(Property $property, string $date): EloquentCollection
    {
        return $this->holding($property)
            ->where('reservation_units.arrival_date', '<=', $date)
            ->where('reservation_units.departure_date', '>=', $date)
            ->with(['roomType', 'wholeRoom', 'guests.guest.tags'])
            ->orderBy('reservation_units.arrival_time')
            ->orderBy('reservation_units.id')
            ->get();
    }

    /**
     * @param  list<int>  $unitIds
     * @param  list<string>  $dates
     * @return array<int, array<string, array{room: int|null, label: string|null}>>
     */
    private function nightRooms(array $unitIds, array $dates): array
    {
        if ($unitIds === []) {
            return [];
        }

        $rows = DB::table('unit_nights as n')
            ->leftJoin('rooms as r', 'r.id', '=', 'n.room_id')
            ->leftJoin('beds as b', 'b.id', '=', 'n.bed_id')
            ->leftJoin('rooms as br', 'br.id', '=', 'b.room_id')
            ->whereIn('n.reservation_unit_id', $unitIds)
            ->whereIn('n.date', $dates)
            ->get(['n.reservation_unit_id', 'n.date', 'n.room_id', 'n.bed_id', 'r.number as room_number', 'b.label as bed_label', 'br.number as bed_room_number']);
        $nights = [];

        foreach ($rows as $row) {
            $nights[(int) $row->reservation_unit_id][(string) $row->date] = [
                'room' => $row->room_id !== null ? (int) $row->room_id : ($row->bed_id !== null ? -((int) $row->bed_id) : null),
                'label' => $row->bed_label !== null
                    ? trim(($row->bed_room_number ?? '').' · '.$row->bed_label, ' ·')
                    : (string) $row->room_number,
            ];
        }

        return $nights;
    }

    /**
     * @param  array<int, array<string, array{room: int|null, label: string|null}>>  $nights
     * @return array<int, string>
     */
    private function roomRemarks(array $nights): array
    {
        $roomIds = [];
        foreach ($nights as $dates) {
            foreach ($dates as $night) {
                if ($night['room'] !== null) {
                    $roomIds[] = $night['room'];
                }
            }
        }

        $roomIds = array_values(array_unique(array_filter($roomIds, static fn (int $id): bool => $id > 0)));

        return $roomIds === [] ? [] : DB::table('room_statuses')->whereIn('room_id', $roomIds)
            ->whereNotNull('remark')->pluck('remark', 'room_id')->all();
    }

    private function flags(ReservationUnit $unit): string
    {
        return $unit->guests->contains(static fn ($attached): bool => $attached->guest->tags->contains(
            static fn ($tag): bool => in_array(mb_strtolower($tag->name), ['tl', 'tour leader'], true),
        )) ? 'TL' : '';
    }

    /** @return EloquentCollection<int, RoomBlock> */
    private function managementBlocks(Property $property, string $date): EloquentCollection
    {
        return RoomBlock::query()
            ->where('room_blocks.property_id', $property->id)
            ->where('room_blocks.reason', RoomBlockReason::OwnerUse->value)
            ->whereNull('room_blocks.completed_at')
            ->where('room_blocks.starts_on', '<=', $date)
            ->where('room_blocks.ends_on', '>=', $date)
            ->with(['room.roomType', 'bed'])
            ->orderBy('room_blocks.id')
            ->get();
    }
}
