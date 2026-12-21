<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\HouseStatusRow;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\RoomBlockReason;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Features\Transportation;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\RoomBlock;
use App\Models\Transportation\UnitTransportLeg;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\DB;

/**
 * Builds the rows of the House status report for one date: who leaves and arrives (by boat or time), room moves,
 * stay-overs, then the rooms blocked for owner use.
 */
final class HouseStatusRows
{
    public function __construct(
        private HouseStatusGroups $groups,
        private HouseStatusDetails $details,
    ) {}

    /**
     * @param  list<int|string>|null  $rowKeys
     * @return list<HouseStatusRow>
     */
    public function build(Property $property, string $date, ?array $rowKeys = null): array
    {
        $previous = CarbonImmutable::parse($date)->subDay()->toDateString();
        $units = $this->units($property, $date);
        $unitIds = array_values(array_map(intval(...), $units->pluck('id')->all()));
        $nights = $this->nightRooms($unitIds, [$previous, $date]);
        $boats = Transportation::allows($property, TransportMode::Boat);
        $legs = $boats ? UnitTransportLeg::query()->where('mode', TransportMode::Boat)
            ->whereIn('reservation_unit_id', $unitIds)->with('departure')->get()
            ->keyBy(static fn (UnitTransportLeg $leg): string => $leg->reservation_unit_id.':'.$leg->direction->value) : collect();
        $rooms = $this->details->rooms($property);
        $warnings = $this->details->warnings($property, $rooms, $date);
        $cleanings = $this->details->cleanings->latestByRoom($property, $date);
        $items = $this->details->itemsByUnit($property, $date);
        $rows = [];

        foreach ($units as $unit) {
            $isDayUse = $unit->stay_type === StayType::DayUse;
            $kind = match (true) {
                $unit->departure_date->toDateString() === $date && ! $isDayUse => 'out',
                $unit->arrival_date->toDateString() === $date => 'in',
                default => 'occ',
            };
            $now = $nights[$unit->id][$date] ?? $nights[$unit->id][$previous] ?? null;
            $before = $nights[$unit->id][$previous] ?? null;
            $isMove = $kind === 'occ' && $before !== null && $now !== null && $before['key'] !== $now['key'];

            if ($kind === 'occ') {
                $group = $isMove
                    ? $this->groups->group('move', __('Room move'), [3, '', ''])
                    : $this->groups->group('occ', __('OCC (stay-over)'), [4, '', '']);
            } else {
                $direction = $kind === 'in' ? TransportDirection::In : TransportDirection::Out;
                $group = $this->groups->movement($unit, $direction, $boats, $legs->get($unit->id.':'.$direction->value));
            }

            $flags = [...($items[$unit->id] ?? []), ...($this->isTourLeader($unit) ? ['TL'] : [])];
            $tile = function (string $key, string $tileKind, ?array $night) use ($unit, $group, $flags, $rooms, $cleanings, $warnings): HouseStatusRow {
                $roomId = $night['room_id'] ?? $unit->whole_room_id;
                $room = $roomId === null ? null : $rooms->get($roomId);

                return new HouseStatusRow(
                    key: $key,
                    group: $group['label'],
                    groupKey: $group['key'],
                    kind: $tileKind,
                    room: (string) ($night['label'] ?? $room->number ?? $unit->roomType->name),
                    label: $this->details->label($room, $unit->roomType),
                    type: $unit->roomType->name,
                    pax: $unit->adults + $unit->children,
                    flags: $tileKind === 'move_out' ? [] : $flags,
                    remark: (string) ($room->status->remark ?? ''),
                    roomId: $room?->id,
                    assigneeId: $room?->status?->assigned_to,
                    warning: $group['warning'],
                    checkedOut: $tileKind === 'out' && $unit->status === UnitStatus::CheckedOut,
                    cleaning: $room === null ? null : ($cleanings[$room->id] ?? null),
                    warnings: $warnings[$roomId] ?? [],
                );
            };

            if ($isMove) {
                $rows[] = [$group['order'], $tile('move:'.$unit->id, 'move_out', $before)];
                $rows[] = [$group['order'], $tile('unit:'.$unit->id, 'move_in', $now)];
            } else {
                $rows[] = [$group['order'], $tile('unit:'.$unit->id, $kind, $now)];
            }
        }

        foreach ($this->managementBlocks($property, $date) as $block) {
            $room = $rooms->get($block->room_id);
            $rows[] = [[5, '', ''], new HouseStatusRow(
                key: 'management:'.$block->id,
                group: __('Management'),
                groupKey: 'management',
                kind: 'management',
                room: $block->room->number.($block->bed_id === null ? '' : ' · '.($block->bed->label ?? '')),
                label: $this->details->label($room, $block->room->roomType),
                type: $block->room->roomType->name,
                pax: 0,
                remark: (string) ($block->notes ?? $room->status->remark ?? ''),
                roomId: $block->room_id,
                cleaning: $cleanings[$block->room_id] ?? null,
                warnings: $warnings[$block->room_id] ?? [],
            )];
        }

        if ($rowKeys !== null) {
            $wanted = array_map(strval(...), $rowKeys);
            $rows = array_values(array_filter($rows, static fn (array $row): bool => in_array($row[1]->key, $wanted, true)));
        }

        usort($rows, static fn (array $a, array $b): int => [$a[0], $a[1]->groupKey, $a[1]->room] <=> [$b[0], $b[1]->groupKey, $b[1]->room]);

        return array_column($rows, 1);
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
            ->with(['roomType', 'guests.guest.tags'])
            ->orderBy('reservation_units.arrival_time')
            ->orderBy('reservation_units.id')
            ->get();
    }

    /**
     * @param  list<int>  $unitIds
     * @param  list<string>  $dates
     * @return array<int, array<string, array{key: int|null, room_id: int|null, label: string|null}>>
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
            ->get(['n.reservation_unit_id', 'n.date', 'n.room_id', 'n.bed_id', 'r.number as room_number', 'b.label as bed_label', 'br.id as bed_room_id', 'br.number as bed_room_number']);
        $nights = [];

        foreach ($rows as $row) {
            $roomId = $row->room_id ?? $row->bed_room_id;

            if ($roomId === null) {
                continue;
            }

            $nights[(int) $row->reservation_unit_id][(string) $row->date] = [
                'key' => $row->bed_id !== null ? -((int) $row->bed_id) : (int) $roomId,
                'room_id' => (int) $roomId,
                'label' => $row->bed_label !== null
                    ? trim(($row->bed_room_number ?? '').' · '.$row->bed_label, ' ·')
                    : (string) $row->room_number,
            ];
        }

        return $nights;
    }

    private function isTourLeader(ReservationUnit $unit): bool
    {
        return $unit->guests->contains(static fn ($attached): bool => $attached->guest->tags->contains(
            static fn ($tag): bool => in_array(mb_strtolower($tag->name), ['tl', 'tour leader'], true),
        ));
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
