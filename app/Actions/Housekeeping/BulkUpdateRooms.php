<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Enums\Housekeeping\HousekeepingBulkAction;
use App\Enums\Housekeeping\HousekeepingRefusal;
use App\Enums\Notifications\NotificationType;
use App\Enums\Rooms\HousekeepingStatus;
use App\Events\Housekeeping\HousekeepingRoomsFlagged;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;

final class BulkUpdateRooms
{
    public function __construct(
        private UpdateHousekeepingRoomStatus $updateRoomStatus,
        private AssignHousekeeper $assignHousekeeper,
        private SetRoomPriority $setRoomPriority,
        private SetRoomRemark $setRoomRemark,
        private SetNeedsMaintenance $setNeedsMaintenance,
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
        ?string $remark = null,
    ): array {
        $rooms = Room::query()
            ->where('property_id', $property->id)
            ->active()
            ->whereIn('id', $roomIds)
            ->with(['property', 'status'])
            ->get();

        $updated = 0;
        $failed = [];
        $changed = [];

        foreach ($rooms as $room) {
            $before = [$room->status?->assigned_to, $room->status?->needs_maintenance];
            $refusal = match ($action) {
                HousekeepingBulkAction::MarkClean => ($this->updateRoomStatus)($actor, $room, HousekeepingStatus::Clean),
                HousekeepingBulkAction::MarkDirty => ($this->updateRoomStatus)($actor, $room, HousekeepingStatus::Dirty),
                HousekeepingBulkAction::MarkInspected => ($this->updateRoomStatus)($actor, $room, HousekeepingStatus::Inspected),
                HousekeepingBulkAction::Assign => ($this->assignHousekeeper)($actor, $room, $assignee, notify: false),
                HousekeepingBulkAction::SetPriority => $this->setPriority($actor, $room, true),
                HousekeepingBulkAction::ClearPriority => $this->setPriority($actor, $room, false),
                HousekeepingBulkAction::AddRemark => ($this->setRoomRemark)($actor, $room, $remark, append: true),
                HousekeepingBulkAction::NeedsMaintenance => $this->flagMaintenance($actor, $room),
            };

            if ($refusal instanceof HousekeepingRefusal) {
                $failed[$room->id] = $refusal->value;
            } else {
                $updated++;

                $wasChanged = match ($action) {
                    HousekeepingBulkAction::Assign => $assignee !== null && $before[0] !== $assignee->id,
                    HousekeepingBulkAction::NeedsMaintenance => $before[1] !== true,
                    default => false,
                };

                if ($wasChanged) {
                    $changed[] = $room->number;
                }
            }
        }

        // One message for the whole action, not one per room.
        if ($changed !== []) {
            HousekeepingRoomsFlagged::dispatch(
                $property->id,
                $action === HousekeepingBulkAction::Assign ? NotificationType::RoomAssigned : NotificationType::RoomNeedsMaintenance,
                $changed,
                $actor->id,
                $action === HousekeepingBulkAction::Assign ? $assignee?->id : null,
            );
        }

        return [
            'updated' => $updated,
            'failed' => $failed,
        ];
    }

    private function flagMaintenance(User $actor, Room $room): null
    {
        ($this->setNeedsMaintenance)($actor, $room, true, notify: false);

        return null;
    }

    private function setPriority(User $actor, Room $room, bool $priority): null
    {
        ($this->setRoomPriority)($actor, $room, $priority, $room->status?->priority_note);

        return null;
    }
}
