<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Enums\Housekeeping\HousekeepingBulkAction;
use App\Enums\Housekeeping\HousekeepingRefusal;
use App\Enums\Rooms\HousekeepingStatus;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;

final class BulkUpdateRooms
{
    public function __construct(
        private UpdateHousekeepingRoomStatus $updateRoomStatus,
        private AssignHousekeeper $assignHousekeeper,
        private SetRoomPriority $setRoomPriority,
    ) {}

    /**
     * Apply a bulk housekeeping action to active property rooms, reporting partial failures per room.
     *
     * @param  list<int>  $roomIds
     * @return array{updated: int, failed: array<int, string>}
     */
    public function __invoke(
        User $actor,
        Property $property,
        array $roomIds,
        HousekeepingBulkAction $action,
        ?User $assignee = null,
    ): array {
        $rooms = Room::query()
            ->where('property_id', $property->id)
            ->active()
            ->whereIn('id', $roomIds)
            ->with('property')
            ->get();

        $updated = 0;
        $failed = [];

        foreach ($rooms as $room) {
            $refusal = match ($action) {
                HousekeepingBulkAction::MarkClean => ($this->updateRoomStatus)($actor, $room, HousekeepingStatus::Clean),
                HousekeepingBulkAction::MarkDirty => ($this->updateRoomStatus)($actor, $room, HousekeepingStatus::Dirty),
                HousekeepingBulkAction::MarkInspected => ($this->updateRoomStatus)($actor, $room, HousekeepingStatus::Inspected),
                HousekeepingBulkAction::Assign => ($this->assignHousekeeper)($actor, $room, $assignee),
                HousekeepingBulkAction::SetPriority => $this->setPriority($actor, $room, true),
                HousekeepingBulkAction::ClearPriority => $this->setPriority($actor, $room, false),
            };

            if ($refusal instanceof HousekeepingRefusal) {
                $failed[$room->id] = $refusal->value;
            } else {
                $updated++;
            }
        }

        return [
            'updated' => $updated,
            'failed' => $failed,
        ];
    }

    private function setPriority(User $actor, Room $room, bool $priority): null
    {
        ($this->setRoomPriority)($actor, $room, $priority);

        return null;
    }
}
