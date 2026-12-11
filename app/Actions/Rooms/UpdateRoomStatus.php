<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Enums\Rooms\HousekeepingStatus;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UpdateRoomStatus
{
    /**
     * Put a room in a housekeeping state. The activity log is the history: each real change
     * records the state it left and the state it entered. Saving the same state writes nothing.
     */
    public function __invoke(User $actor, Room $room, HousekeepingStatus $status): void
    {
        DB::transaction(function () use ($actor, $room, $status): void {
            Property::query()->lockForUpdate()->findOrFail($room->property_id);

            $locked = Room::query()
                ->where('property_id', $room->property_id)
                ->lockForUpdate()
                ->findOrFail($room->id);

            $roomStatus = RoomStatus::query()
                ->where('room_id', $locked->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($roomStatus->status === $status) {
                return;
            }

            $from = $roomStatus->status;

            $roomStatus->forceFill([
                'status' => $status,
                'last_changed_by' => $actor->id,
                'last_changed_at' => now(),
            ])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('room_status.changed')
                ->withProperties([
                    'property_id' => $room->property_id,
                    'room_id' => $locked->id,
                    'from' => $from->value,
                    'to' => $status->value,
                ])
                ->tap(static fn ($activity) => $activity->property_id = $room->property_id)
                ->log('Room status changed');
        });
    }
}
