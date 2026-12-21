<?php

declare(strict_types=1);

namespace App\Services\Housekeeping;

use App\Enums\Housekeeping\HousekeepingStay;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\HousekeepingStatus;
use App\Models\Housekeeping\RoomCleaning;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use Illuminate\Support\Collection;

/**
 * Formats one housekeeping board room row (and its dorm beds) without financial or guest contact fields.
 */
final class HousekeepingRowBuilder
{
    /**
     * @param  Collection<int, RoomBlock>  $bedBlocks
     * @param  Collection<int, RoomCleaning>  $cleanings
     * @param  Collection<int, array{unit: ReservationUnit, room_id: int|null, bed_id: int|null}>  $allUnits
     * @return array<string, mixed>
     */
    public function build(
        Room $room,
        string $day,
        ?RoomBlock $block,
        Collection $bedBlocks,
        Collection $cleanings,
        Collection $allUnits,
        bool $canUpdate,
        bool $canInspect,
        string $checkInTime,
        string $checkOutTime,
        string $timeZone,
    ): array {
        $statusModel = $room->status;
        $hkStatus = $statusModel->status ?? HousekeepingStatus::Clean;
        $isBlocked = $block !== null;
        $effectiveStatus = $isBlocked ? 'out_of_service' : $hkStatus->value;

        $moves = $isBlocked || ! $canUpdate ? [] : $this->allowedMoves($hkStatus, $canInspect);

        /** @var list<array{unit: ReservationUnit, room_id: int|null, bed_id: int|null}> $roomUnits */
        $roomUnits = array_values($allUnits->filter(static fn (array $entry): bool => $entry['room_id'] === $room->id)->all());
        $stayInfo = $this->classifyStay($roomUnits, $day, $checkInTime, $checkOutTime);

        $openCleaning = $cleanings->first(static fn (RoomCleaning $c): bool => $c->finished_at === null);
        $cleaningRows = $cleanings->map(static fn (RoomCleaning $c): array => [
            'id' => $c->id,
            'housekeeper_id' => $c->housekeeper_id,
            'housekeeper_name' => $c->housekeeper->name,
            'started_at' => $c->started_at->toIso8601String(),
            'finished_at' => $c->finished_at?->toIso8601String(),
            'duration_minutes' => $c->durationMinutes(),
            'date' => $c->started_at->setTimezone($timeZone)->toDateString(),
            'finished_date' => $c->finished_at?->setTimezone($timeZone)->toDateString(),
            'started_time' => $c->started_at->setTimezone($timeZone)->format('H:i'),
            'finished_time' => $c->finished_at?->setTimezone($timeZone)->format('H:i'),
        ])->values()->all();

        $isDorm = $room->roomType->sellsBeds();
        $beds = $isDorm ? $this->buildBeds($room, $isBlocked, $bedBlocks, $roomUnits, $day, $canUpdate, $canInspect) : [];

        return [
            'room_id' => $room->id,
            'number' => $room->number,
            'room_type_id' => $room->room_type_id,
            'room_type_name' => $room->roomType->name,
            'room_group_id' => $room->room_group_id,
            'room_group_name' => $room->roomGroup?->name,
            'is_dorm' => $isDorm,
            'status' => $effectiveStatus,
            'raw_status' => $hkStatus->value,
            'moves' => $moves,
            'out_of_service' => $block === null ? null : [
                'reason' => $block->reason->value,
                'starts_on' => $block->starts_on->toDateString(),
                'ends_on' => $block->ends_on->toDateString(),
            ],
            'assigned_to' => $statusModel?->assigned_to,
            'assignee_name' => $statusModel?->assignee?->name,
            'is_priority' => (bool) ($statusModel->is_priority ?? false),
            'priority_note' => $statusModel?->priority_note,
            'guest_remark' => $stayInfo['guest_remark'],
            'dirty_reason' => $hkStatus === HousekeepingStatus::Dirty && ! $isBlocked ? $this->dirtyReason($stayInfo['stay']) : null,
            'do_not_disturb' => $statusModel?->do_not_disturb_on?->toDateString() === $day,
            'needs_maintenance' => (bool) ($statusModel->needs_maintenance ?? false),
            'remark' => $statusModel?->remark,
            'stay' => $stayInfo['stay']->value,
            'guest_name' => $stayInfo['guest_name'],
            'adults' => $stayInfo['adults'],
            'children' => $stayInfo['children'],
            'arriving_today' => $stayInfo['arriving_today'],
            'departing_today' => $stayInfo['departing_today'],
            'arrival_time' => $stayInfo['arrival_time'],
            'departure_time' => $stayInfo['departure_time'],
            'cleaning_in_progress' => $openCleaning !== null,
            'cleanings' => $cleaningRows,
            'beds' => $beds,
        ];
    }

    /** Why a dirty room needs cleaning. Worked out on every load, never stored. */
    private function dirtyReason(HousekeepingStay $stay): ?string
    {
        return match ($stay) {
            HousekeepingStay::CheckedOut => (string) __('Checked out today'),
            HousekeepingStay::InHouse, HousekeepingStay::DueOut, HousekeepingStay::Turnover => (string) __('Guest in house'),
            default => null,
        };
    }

    /**
     * @return list<string>
     */
    private function allowedMoves(HousekeepingStatus $current, bool $canInspect): array
    {
        $moves = [];

        foreach (HousekeepingStatus::cases() as $target) {
            if ($target === $current || ! $current->canTransitionTo($target)) {
                continue;
            }

            if ($target === HousekeepingStatus::Inspected && ! $canInspect) {
                continue;
            }

            $moves[] = $target->value;
        }

        return $moves;
    }

    /**
     * @param  list<array{unit: ReservationUnit, room_id: int|null, bed_id: int|null}>  $units
     * @return array{stay: HousekeepingStay, guest_name: ?string, adults: int, children: int, arriving_today: bool, departing_today: bool, arrival_time: ?string, departure_time: ?string, guest_remark: ?string}
     */
    private function classifyStay(array $units, string $day, string $checkInTime, string $checkOutTime): array
    {
        $collection = collect($units);
        $arriving = $collection->first(static fn (array $e): bool => $e['unit']->arrival_date->toDateString() === $day && $e['unit']->status === UnitStatus::Confirmed);
        $departing = $collection->first(static fn (array $e): bool => $e['unit']->departure_date->toDateString() === $day && $e['unit']->status === UnitStatus::CheckedIn);
        $inHouse = $collection->first(static fn (array $e): bool => $e['unit']->status === UnitStatus::CheckedIn && $e['unit']->departure_date->toDateString() > $day);
        $checkedOut = $collection->first(static fn (array $e): bool => $e['unit']->status === UnitStatus::CheckedOut && $e['unit']->departure_date->toDateString() === $day);

        $stay = match (true) {
            $departing !== null && $arriving !== null => HousekeepingStay::Turnover,
            $departing !== null => HousekeepingStay::DueOut,
            $arriving !== null => HousekeepingStay::Arriving,
            $inHouse !== null => HousekeepingStay::InHouse,
            $checkedOut !== null => HousekeepingStay::CheckedOut,
            default => HousekeepingStay::Vacant,
        };

        $primaryEntry = $inHouse ?? $arriving ?? $departing ?? $checkedOut;
        $guestName = $primaryEntry !== null ? $primaryEntry['unit']->guests->first()?->guest->full_name : null;

        $tonightUnits = $collection->filter(static fn (array $e): bool => in_array($e['unit']->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)
            && $e['unit']->arrival_date->toDateString() <= $day
            && $e['unit']->departure_date->toDateString() > $day);

        $paxSource = $tonightUnits->isNotEmpty()
            ? $tonightUnits
            : ($departing !== null ? collect([$departing]) : ($checkedOut !== null ? collect([$checkedOut]) : collect()));

        return [
            'stay' => $stay,
            'guest_name' => $guestName,
            'guest_remark' => $primaryEntry !== null ? $primaryEntry['unit']->reservation->remarks->first()?->body : null,
            'adults' => (int) $paxSource->sum(static fn (array $e): int => $e['unit']->adults),
            'children' => (int) $paxSource->sum(static fn (array $e): int => $e['unit']->children),
            'arriving_today' => $arriving !== null,
            'departing_today' => $departing !== null || $checkedOut !== null,
            'arrival_time' => $arriving !== null ? substr($checkInTime, 0, 5) : null,
            'departure_time' => ($departing !== null || $checkedOut !== null) ? substr($checkOutTime, 0, 5) : null,
        ];
    }

    /**
     * @param  Collection<int, RoomBlock>  $bedBlocks
     * @param  list<array{unit: ReservationUnit, room_id: int|null, bed_id: int|null}>  $roomUnits
     * @return list<array<string, mixed>>
     */
    private function buildBeds(
        Room $room,
        bool $roomBlocked,
        Collection $bedBlocks,
        array $roomUnits,
        string $day,
        bool $canUpdate,
        bool $canInspect,
    ): array {
        return array_values($room->beds->map(function (Bed $bed) use ($roomBlocked, $bedBlocks, $roomUnits, $day, $canUpdate, $canInspect): array {
            $bedBlocked = $roomBlocked || $bedBlocks->has($bed->id);
            $bedStatus = $bed->status->status ?? HousekeepingStatus::Clean;
            $bedUnits = array_values(array_filter($roomUnits, static fn (array $e): bool => $e['bed_id'] === $bed->id));
            $stayInfo = $this->classifyStay($bedUnits, $day, '15:00', '12:00');

            return [
                'bed_id' => $bed->id,
                'label' => $bed->label,
                'status' => $bedBlocked ? 'out_of_service' : $bedStatus->value,
                'raw_status' => $bedStatus->value,
                'moves' => $bedBlocked || ! $canUpdate ? [] : $this->allowedMoves($bedStatus, $canInspect),
                'stay' => $stayInfo['stay']->value,
                'guest_name' => $stayInfo['guest_name'],
                'guest_remark' => $stayInfo['guest_remark'],
            ];
        })->all());
    }
}
