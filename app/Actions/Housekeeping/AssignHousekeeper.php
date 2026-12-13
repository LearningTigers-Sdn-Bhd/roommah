<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Enums\Housekeeping\HousekeepingRefusal;
use App\Models\Platform\Activity;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use App\Models\User;
use App\Services\Housekeeping\HousekeepingStaff;
use Illuminate\Support\Facades\DB;

final class AssignHousekeeper
{
    public function __construct(
        private HousekeepingStaff $staff,
    ) {}

    public function __invoke(User $actor, Room $room, ?User $assignee): ?HousekeepingRefusal
    {
        $room->loadMissing('property');

        if ($assignee !== null) {
            $refusal = $this->staff->refusalFor($room->property, $assignee);

            if ($refusal !== null) {
                return $refusal;
            }
        }

        return DB::transaction(function () use ($actor, $room, $assignee): ?HousekeepingRefusal {
            $roomStatus = RoomStatus::query()->where('room_id', $room->id)->lockForUpdate()->firstOrFail();

            if ($roomStatus->assigned_to === $assignee?->id) {
                return null;
            }

            $from = $roomStatus->assigned_to;
            $roomStatus->forceFill(['assigned_to' => $assignee?->id])->save();

            activity()
                ->performedOn($room)
                ->causedBy($actor)
                ->event('housekeeping.assigned')
                ->withProperties([
                    'room_id' => $room->id,
                    'from' => $from,
                    'to' => $assignee?->id,
                ])
                ->tap(static function (Activity $activity) use ($room): void {
                    $activity->property_id = $room->property_id;
                })
                ->log('Housekeeper assigned');

            return null;
        });
    }
}
