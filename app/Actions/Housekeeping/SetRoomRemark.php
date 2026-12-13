<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Models\Platform\Activity;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetRoomRemark
{
    public function __invoke(User $actor, Room $room, ?string $remark): void
    {
        $normalized = $remark !== null && trim($remark) !== '' ? trim($remark) : null;

        DB::transaction(function () use ($actor, $room, $normalized): void {
            $roomStatus = RoomStatus::query()->where('room_id', $room->id)->lockForUpdate()->firstOrFail();

            if ($roomStatus->remark === $normalized) {
                return;
            }

            $roomStatus->forceFill(['remark' => $normalized])->save();

            activity()
                ->performedOn($room)
                ->causedBy($actor)
                ->event('housekeeping.remark_set')
                ->withProperties(['room_id' => $room->id])
                ->tap(static function (Activity $activity) use ($room): void {
                    $activity->property_id = $room->property_id;
                })
                ->log('Room remark updated');
        });
    }
}
