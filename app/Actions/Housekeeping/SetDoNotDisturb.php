<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Models\Platform\Activity;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SetDoNotDisturb
{
    public function __invoke(User $actor, Room $room, bool $on, CarbonImmutable $date): void
    {
        DB::transaction(function () use ($actor, $room, $on, $date): void {
            $roomStatus = RoomStatus::query()->where('room_id', $room->id)->lockForUpdate()->firstOrFail();
            $wanted = $on ? $date->toDateString() : null;

            if ($roomStatus->do_not_disturb_on?->toDateString() === $wanted) {
                return;
            }

            $roomStatus->forceFill(['do_not_disturb_on' => $wanted])->save();

            activity()
                ->performedOn($room)
                ->causedBy($actor)
                ->event('housekeeping.dnd_set')
                ->withProperties([
                    'room_id' => $room->id,
                    'do_not_disturb' => $on,
                    'date' => $date->toDateString(),
                ])
                ->tap(static function (Activity $activity) use ($room): void {
                    $activity->property_id = $room->property_id;
                })
                ->log('Room do not disturb updated');
        });
    }
}
