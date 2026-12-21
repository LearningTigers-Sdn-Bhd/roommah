<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Enums\Housekeeping\HousekeepingRefusal;
use App\Models\Housekeeping\RoomCleaning;
use App\Models\Platform\Activity;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use App\Models\User;
use App\Services\Housekeeping\HousekeepingDate;
use App\Services\Housekeeping\HousekeepingStaff;
use App\Services\Housekeeping\RoomOutOfService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class StartRoomCleaning
{
    public function __construct(
        private RoomOutOfService $outOfService,
        private HousekeepingDate $housekeepingDate,
        private HousekeepingStaff $staff,
        private AssignHousekeeper $assign,
    ) {}

    public function __invoke(User $actor, Room $room, User $housekeeper): ?HousekeepingRefusal
    {
        $room->loadMissing('property');
        try {
            return DB::transaction(function () use ($actor, $room, $housekeeper): ?HousekeepingRefusal {
                $refusal = $this->staff->refusalFor($room->property, $housekeeper);
                if ($refusal !== null) {
                    return $refusal;
                }

                RoomStatus::query()->where('room_id', $room->id)->lockForUpdate()->firstOrFail();
                $date = $this->housekeepingDate->for($room->property);

                if ($this->outOfService->roomBlock($room, $date) !== null) {
                    return HousekeepingRefusal::OutOfService;
                }

                if (RoomCleaning::query()->where('room_id', $room->id)->whereNull('finished_at')->exists()) {
                    return HousekeepingRefusal::CleaningInProgress;
                }

                $cleaning = new RoomCleaning([
                    'date' => $date->toDateString(),
                    'housekeeper_id' => $housekeeper->id,
                    'started_at' => now(),
                    'created_by' => $actor->id,
                ]);
                $cleaning->property_id = $room->property_id;
                $cleaning->room_id = $room->id;
                $cleaning->save();

                activity()
                    ->performedOn($cleaning)
                    ->causedBy($actor)
                    ->event('room_cleaning.started')
                    ->withProperties([
                        'room_id' => $room->id,
                        'housekeeper_id' => $housekeeper->id,
                    ])
                    ->tap(static function (Activity $activity) use ($room): void {
                        $activity->property_id = $room->property_id;
                    })
                    ->log('Room cleaning started');

                ($this->assign)($actor, $room, $housekeeper, notify: false);

                return null;
            });
        } catch (UniqueConstraintViolationException) {
            return HousekeepingRefusal::CleaningInProgress;
        }
    }
}
