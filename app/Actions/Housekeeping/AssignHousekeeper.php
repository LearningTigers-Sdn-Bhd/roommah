<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Enums\Housekeeping\HousekeepingRefusal;
use App\Enums\Notifications\NotificationType;
use App\Events\Housekeeping\HousekeepingRoomsFlagged;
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

    public function __invoke(User $actor, Room $room, ?User $assignee, bool $notify = true): ?HousekeepingRefusal
    {
        $room->loadMissing('property');

        return DB::transaction(function () use ($actor, $room, $assignee, $notify): ?HousekeepingRefusal {
            if ($assignee !== null && ($refusal = $this->staff->refusalFor($room->property, $assignee)) !== null) {
                return $refusal;
            }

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

            if ($notify && $assignee !== null) {
                HousekeepingRoomsFlagged::dispatch($room->property_id, NotificationType::RoomAssigned, [$room->number], $actor->id, $assignee->id);
            }

            return null;
        });
    }
}
