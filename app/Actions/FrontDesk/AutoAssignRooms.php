<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\AssignBed;
use App\Actions\Reservations\AssignmentResult;
use App\Actions\Reservations\AssignRoom;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\SellUnit;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Availability\FreeUnits;
use App\Services\FrontDesk\Contracts\RoomAssignmentPriority;
use Illuminate\Support\Facades\DB;

/**
 * Assigns the first free room or bed for an overnight unit's full stay in deterministic preference order:
 * eligible preferred rooms first, then cleanliness, room group, room and bed position.
 */
final class AutoAssignRooms
{
    public function __construct(
        private FreeUnits $freeUnits,
        private AssignRoom $assignRoom,
        private AssignBed $assignBed,
        private RoomAssignmentPriority $roomPriority,
    ) {}

    public function __invoke(?User $actor, ReservationUnit $unit, bool $readyOnly = false): AssignmentResult
    {
        $roomType = RoomType::query()->where('property_id', $unit->property_id)->findOrFail($unit->room_type_id);
        $isBed = $roomType->sell_unit === SellUnit::Bed;

        $free = array_map(
            static fn ($item): int => $item->id,
            $this->freeUnits->forStay(
                $roomType,
                $unit->arrival_date,
                $unit->departure_date,
                $unit->id,
                $unit->arrival_time,
                $unit->departure_time,
            ),
        );

        $result = AssignmentResult::refused(AssignmentResult::REFUSAL_NO_FREE_UNIT);

        foreach ($this->inOrder($unit->property_id, $free, $isBed, $readyOnly) as $id) {
            $result = $isBed
                ? ($this->assignBed)($actor, $unit, Bed::query()->findOrFail($id))
                : ($this->assignRoom)($actor, $unit, Room::query()->where('property_id', $unit->property_id)->findOrFail($id));

            if (! $result->isRefused()) {
                return $result;
            }
        }

        return $result;
    }

    /**
     * @param  list<int>  $unitIds
     * @return list<int>
     */
    private function inOrder(int $propertyId, array $unitIds, bool $isBed, bool $readyOnly): array
    {
        if ($unitIds === []) {
            return [];
        }

        $query = DB::table('rooms')
            ->where('rooms.property_id', $propertyId)
            ->leftJoin('room_groups', 'room_groups.id', '=', 'rooms.room_group_id')
            ->leftJoin('room_statuses', 'room_statuses.room_id', '=', 'rooms.id');

        if ($isBed) {
            $query->join('beds', 'beds.room_id', '=', 'rooms.id')
                ->whereIn('beds.id', $unitIds)
                ->select('beds.id');
        } else {
            $query->whereIn('rooms.id', $unitIds)->select('rooms.id');
        }

        if ($readyOnly) {
            $status = 'room_statuses.status';
            if ($isBed) {
                $query->join('bed_statuses', 'bed_statuses.bed_id', '=', 'beds.id');
                $status = 'bed_statuses.status';
            }
            $query->whereIn($status, [HousekeepingStatus::Clean->value, HousekeepingStatus::Inspected->value]);
        }

        $preferred = $this->roomPriority->preferredRoomIds($propertyId);

        if ($preferred !== []) {
            $placeholders = implode(',', array_fill(0, count($preferred), '?'));
            $query->orderByRaw("CASE WHEN rooms.id IN ({$placeholders}) THEN 0 ELSE 1 END", $preferred);
        }

        return array_values($query
            ->orderByRaw("CASE WHEN room_statuses.status = 'dirty' THEN 1 ELSE 0 END")
            ->orderByRaw('room_groups.position IS NULL')
            ->orderBy('room_groups.position')
            ->orderBy('rooms.position')
            ->orderBy('rooms.id')
            ->when($isBed, static fn ($q) => $q->orderBy('beds.position')->orderBy('beds.id'))
            ->pluck('id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());
    }
}
