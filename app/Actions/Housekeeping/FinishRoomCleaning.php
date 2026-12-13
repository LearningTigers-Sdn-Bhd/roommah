<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Enums\Housekeeping\HousekeepingRefusal;
use App\Enums\Rooms\HousekeepingStatus;
use App\Models\Housekeeping\RoomCleaning;
use App\Models\Platform\Activity;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class FinishRoomCleaning
{
    public function __construct(
        private UpdateHousekeepingRoomStatus $updateRoomStatus,
    ) {}

    public function __invoke(User $actor, Room $room): ?HousekeepingRefusal
    {
        return DB::transaction(function () use ($actor, $room): ?HousekeepingRefusal {
            $roomStatus = RoomStatus::query()->where('room_id', $room->id)->lockForUpdate()->firstOrFail();
            $open = RoomCleaning::query()
                ->where('room_id', $room->id)
                ->whereNull('finished_at')
                ->lockForUpdate()
                ->first();

            if ($open === null) {
                return HousekeepingRefusal::NoOpenCleaning;
            }

            $open->forceFill([
                'finished_at' => now(),
                'updated_by' => $actor->id,
            ])->save();

            activity()
                ->performedOn($open)
                ->causedBy($actor)
                ->event('room_cleaning.finished')
                ->withProperties([
                    'room_id' => $room->id,
                    'duration_minutes' => $open->durationMinutes(),
                ])
                ->tap(static function (Activity $activity) use ($room): void {
                    $activity->property_id = $room->property_id;
                })
                ->log('Room cleaning finished');

            // Only advance Dirty -> Clean; never downgrade an Inspected room.
            if ($roomStatus->status === HousekeepingStatus::Dirty) {
                ($this->updateRoomStatus)($actor, $room, HousekeepingStatus::Clean);
            }

            return null;
        });
    }
}
