<?php

declare(strict_types=1);

namespace App\Services\Housekeeping;

use App\Enums\Reservations\RemarkKind;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Staff\PermissionEnum;
use App\Models\Housekeeping\RoomCleaning;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Builds the property-scoped Housekeeping board in fixed O(1) queries.
 * Privacy guarantee: never selects or returns financial amounts or guest contact/PII fields.
 */
final class HousekeepingBoardBuilder
{
    public function __construct(
        private HousekeepingDate $housekeepingDate,
        private HousekeepingRowBuilder $rowBuilder,
    ) {}

    /**
     * @param  list<int>  $roomIds  Empty means the entire board.
     * @return array{date: string, counts: array<string, int>, rooms: list<array<string, mixed>>}
     */
    public function build(Property $property, User $viewer, array $roomIds = []): array
    {
        $property->loadMissing('settings');
        $date = $this->housekeepingDate->for($property);
        $day = $date->toDateString();

        $canUpdate = $viewer->can(PermissionEnum::HousekeepingUpdate->value);
        $canInspect = $viewer->can(PermissionEnum::HousekeepingInspect->value);

        $rooms = Room::query()
            ->when($roomIds !== [], static fn ($query) => $query->whereIn('id', $roomIds))
            ->where('property_id', $property->id)
            ->active()
            ->with([
                'roomType:id,name,sell_unit,print_label',
                'roomGroup:id,name',
                'status.assignee:id,name',
                'beds' => static fn ($q) => $q->active()->orderBy('position')->orderBy('id')->with('status'),
            ])
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        $blocks = RoomBlock::query()
            ->where('property_id', $property->id)
            ->whereNull('completed_at')
            ->whereDate('starts_on', '<=', $day)
            ->whereDate('ends_on', '>=', $day)
            ->get();

        $roomBlocks = $blocks->whereNull('bed_id')->keyBy('room_id');
        $bedBlocks = $blocks->whereNotNull('bed_id')->keyBy('bed_id');

        $cleanings = RoomCleaning::query()
            ->where('property_id', $property->id)
            ->where(static fn ($q) => $q->whereDate('date', $day)->orWhereNull('finished_at'))
            ->with('housekeeper:id,name')
            ->orderBy('started_at')
            ->get()
            ->groupBy('room_id');

        $stayUnits = $this->loadDayUnits($property, $date);
        $canViewGuests = $viewer->can(PermissionEnum::GuestsView->value);

        $rows = [];
        $counts = [
            'total' => 0,
            'dirty' => 0,
            'clean' => 0,
            'inspected' => 0,
            'out_of_service' => 0,
            'priority' => 0,
            'dnd' => 0,
            'maintenance' => 0,
        ];

        $checkInTime = $property->settings->check_in_time ?? '15:00';
        $checkOutTime = $property->settings->check_out_time ?? '12:00';
        $timeZone = $property->settings->time_zone ?? 'UTC';

        foreach ($rooms as $room) {
            $row = $this->rowBuilder->build(
                $room,
                $day,
                $roomBlocks->get($room->id),
                $bedBlocks,
                $cleanings->get($room->id, collect()),
                $stayUnits,
                $canUpdate,
                $canInspect,
                $checkInTime,
                $checkOutTime,
                $timeZone,
            );

            if (! $canViewGuests) {
                $row['guest_name'] = null;
                foreach ($row['beds'] as $index => $bed) {
                    $row['beds'][$index]['guest_name'] = null;
                }
            }
            $rows[] = $row;
            $counts['total']++;
            $counts[$row['status']] = ($counts[$row['status']] ?? 0) + 1;

            if ($row['is_priority']) {
                $counts['priority']++;
            }

            if ($row['do_not_disturb']) {
                $counts['dnd']++;
            }

            if ($row['needs_maintenance']) {
                $counts['maintenance']++;
            }
        }

        return [
            'date' => $day,
            'counts' => $counts,
            'rooms' => $rows,
        ];
    }

    /**
     * @return Collection<int, array{unit: ReservationUnit, room_id: int|null, bed_id: int|null}>
     */
    private function loadDayUnits(Property $property, CarbonImmutable $date): Collection
    {
        $day = $date->toDateString();
        $yesterday = $date->subDay()->toDateString();

        $nights = UnitNight::query()
            ->whereIn('date', [$day, $yesterday])
            ->whereHas('reservationUnit', static fn ($q) => $q
                ->where('property_id', $property->id)
                ->whereIn('status', [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value]))
            ->with([
                'bed:id,room_id',
                'reservationUnit:id,property_id,reservation_id,room_type_id,status,arrival_date,departure_date,adults,children',
                'reservationUnit.reservation:id',
                'reservationUnit.reservation.remarks' => static fn ($q) => $q->where('kind', RemarkKind::Housekeeping->value),
                'reservationUnit.guests' => static fn ($q) => $q->orderByDesc('is_primary')->orderBy('id')->with('guest:id,full_name'),
            ])
            ->get();

        $mapped = [];

        foreach ($nights as $night) {
            $unit = $night->reservationUnit;

            if (! $unit instanceof ReservationUnit) {
                continue;
            }

            $key = $unit->id;

            if (! isset($mapped[$key]) || $night->date->toDateString() === $day) {
                $mapped[$key] = [
                    'unit' => $unit,
                    'room_id' => $night->room_id ?? $night->bed?->room_id,
                    'bed_id' => $night->bed_id,
                ];
            }
        }

        return collect(array_values($mapped));
    }
}
