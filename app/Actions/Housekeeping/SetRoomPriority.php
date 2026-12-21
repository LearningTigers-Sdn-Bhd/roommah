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
    public function __invoke(User $actor, Room $room, bool $priority, ?string $note = null): void
    {
        DB::transaction(function () use ($actor, $room, $priority, $note): void {
            $roomStatus = RoomStatus::query()->where('room_id', $room->id)->lockForUpdate()->firstOrFail();

            // A note only means something while the flag is up.
            $note = $priority ? $note : null;

            if ($roomStatus->is_priority === $priority && $roomStatus->priority_note === $note) {
                return;
            }

            $roomStatus->forceFill(['is_priority' => $priority, 'priority_note' => $note])->save();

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
