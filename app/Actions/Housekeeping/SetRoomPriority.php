<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Models\Platform\Activity;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetRoomPriority
{
    public function __invoke(User $actor, Room $room, bool $priority): void
    {
        DB::transaction(function () use ($actor, $room, $priority): void {
            $roomStatus = RoomStatus::query()->where('room_id', $room->id)->lockForUpdate()->firstOrFail();

            if ($roomStatus->is_priority === $priority) {
                return;
            }

            $roomStatus->forceFill(['is_priority' => $priority])->save();

            activity()
                ->performedOn($room)
                ->causedBy($actor)
                ->event('housekeeping.priority_set')
                ->withProperties(['room_id' => $room->id, 'is_priority' => $priority])
                ->tap(static function (Activity $activity) use ($room): void {
                    $activity->property_id = $room->property_id;
                })
                ->log('Room priority updated');
        });
    }
}
